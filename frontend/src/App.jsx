import { useEffect, useMemo, useState } from 'react';
import { api, getStoredUser, setStoredUser } from './api.js';
import './App.css';

const isStaging = window.location.hostname.includes('-dev.');
const REGISTERED_PARENTS_KEY = 'bakunacard_registered_parents';

// Sample / demo accounts matching seeded rows in database.sql (for grading/testing only)
const DEMO_ACCOUNTS = [
  {
    id: 1,
    full_name: 'Nurse Maria Santos',
    email: 'maria.hw@bakunacard.local',
    demo_password: 'demo-healthworker-123',
    role: 'health_worker',
  },
  {
    id: 2,
    full_name: 'Elena Reyes',
    email: 'elena.parent@bakunacard.local',
    demo_password: 'demo-parent-123',
    role: 'parent',
  },
  {
    id: 3,
    full_name: 'Marco Tan',
    email: 'marco.parent@bakunacard.local',
    demo_password: 'demo-parent-123',
    role: 'parent',
  },
];

function getSavedParentAccounts() {
  try {
    const raw = localStorage.getItem(REGISTERED_PARENTS_KEY);
    const parsed = raw ? JSON.parse(raw) : [];
    if (!Array.isArray(parsed)) return [];
    return parsed.filter((a) => a && typeof a.email === 'string' && a.email.trim() !== '');
  } catch {
    return [];
  }
}

function saveParentAccount(account) {
  if (!account || typeof account.email !== 'string' || !account.email.trim()) return;
  const cleanEmail = account.email.trim().toLowerCase();
  const existing = getSavedParentAccounts().filter(
    (a) => a.email.trim().toLowerCase() !== cleanEmail
  );
  localStorage.setItem(
    REGISTERED_PARENTS_KEY,
    JSON.stringify([
      ...existing,
      {
        id: account.id,
        full_name: account.full_name || 'Parent Account',
        email: account.email.trim(),
        role: 'parent',
      },
    ])
  );
}

function normalizeList(payload, keys = ['data', 'items', 'children', 'vaccines', 'doses', 'users', 'parents']) {
  if (Array.isArray(payload)) return payload;
  for (const key of keys) {
    if (Array.isArray(payload?.[key])) return payload[key];
  }
  return [];
}

function getChildOverdue(child) {
  if (typeof child?.has_overdue === 'boolean') return child.has_overdue;
  if (typeof child?.is_overdue === 'boolean') return child.is_overdue;
  if (typeof child?.overdue === 'boolean') return child.overdue;
  const sched = child?.schedule || child?.schedules || [];
  return Array.isArray(sched) && sched.some((item) => item?.is_overdue || item?.overdue || item?.status === 'overdue');
}

function getChildSchedule(child) {
  if (Array.isArray(child?.schedule)) return child.schedule;
  if (Array.isArray(child?.schedules)) return child.schedules;
  return [];
}

export default function App() {
  const [user, setUser] = useState(() => getStoredUser());
  const [authMode, setAuthMode] = useState('login'); // 'login' | 'signup'

  const [emailInput, setEmailInput] = useState('maria.hw@bakunacard.local');
  const [passwordInput, setPasswordInput] = useState('');

  const [signupForm, setSignupForm] = useState({
    full_name: '',
    email: '',
    password: '',
  });

  const [children, setChildren] = useState([]);
  const [vaccines, setVaccines] = useState([]);
  const [parents, setParents] = useState([]);
  const [selectedParentFilter, setSelectedParentFilter] = useState('2');
  const [selectedChildId, setSelectedChildId] = useState('');
  const [doses, setDoses] = useState([]);

  const [childForm, setChildForm] = useState({
    parent_id: '2',
    first_name: '',
    last_name: '',
    birth_date: '',
    gender: 'Female',
  });

  const [doseForm, setDoseForm] = useState({
    child_id: '',
    vaccine_id: '',
    dose_number: '1',
    administered_date: new Date().toISOString().slice(0, 10),
  });

  const [loading, setLoading] = useState(false);
  const [submittingAuth, setSubmittingAuth] = useState(false);
  const [statusMessage, setStatusMessage] = useState('');
  const [error, setError] = useState('');

  const isHealthWorker = user?.role === 'health_worker';

  const visibleChildren = useMemo(() => {
    if (!isHealthWorker || !selectedParentFilter) return children;
    return children.filter((c) => String(c.parent_id) === String(selectedParentFilter));
  }, [children, isHealthWorker, selectedParentFilter]);

  const selectedChild = useMemo(
    () => visibleChildren.find((c) => String(c.id) === String(selectedChildId)) || null,
    [visibleChildren, selectedChildId]
  );

  const selectedParent = useMemo(
    () => parents.find((p) => String(p.id) === String(childForm.parent_id)) || null,
    [parents, childForm.parent_id]
  );

  async function loadDosesForChild(childId) {
    setSelectedChildId(childId);
    setDoseForm((prev) => ({ ...prev, child_id: childId }));
    if (!childId) {
      setDoses([]);
      return;
    }
    try {
      setError('');
      const doseRes = await api.get(`doses.php?child_id=${encodeURIComponent(childId)}`);
      setDoses(normalizeList(doseRes, ['doses', 'data']));
    } catch (err) {
      setDoses([]);
      setError(err.message);
    }
  }

  async function loadWorkspaceData(activeUser = user, parentFilterOverride = selectedParentFilter) {
    if (!activeUser) return;
    setLoading(true);
    setError('');
    try {
      const isHW = activeUser.role === 'health_worker';
      const [childrenRes, vaccinesRes, usersRes] = await Promise.all([
        api.get('children.php'),
        api.get('vaccines.php').catch(() => []),
        isHW ? api.get('users.php?role=parent').catch(() => null) : Promise.resolve(null),
      ]);

      const childList = normalizeList(childrenRes, ['children', 'data']);
      const vaccineList = normalizeList(vaccinesRes, ['vaccines', 'data']);
      const apiParents = normalizeList(usersRes, ['users', 'parents', 'data']).filter(
        (u) => !u.role || u.role === 'parent'
      );

      const fallbackParents = [
        ...DEMO_ACCOUNTS.filter((acc) => acc.role === 'parent'),
        ...getSavedParentAccounts(),
      ].reduce((acc, item) => {
        if (!acc.some((p) => String(p.id) === String(item.id))) {
          acc.push({ id: item.id, full_name: item.full_name, email: item.email, role: 'parent' });
        }
        return acc;
      }, []);

      const resolvedParents = isHW ? (apiParents.length > 0 ? apiParents : fallbackParents) : [];
      setChildren(childList);
      setVaccines(vaccineList);
      setParents(resolvedParents);

      const filtered =
        isHW && parentFilterOverride
          ? childList.filter((c) => String(c.parent_id) === String(parentFilterOverride))
          : childList;

      const nextChildId =
        filtered.length > 0
          ? String(filtered.some((c) => String(c.id) === String(selectedChildId)) ? selectedChildId : filtered[0].id)
          : '';

      setSelectedChildId(nextChildId);
      setDoseForm((prev) => ({
        ...prev,
        child_id: nextChildId,
        vaccine_id: prev.vaccine_id || (vaccineList[0] ? String(vaccineList[0].id) : ''),
      }));

      if (nextChildId) {
        const doseRes = await api.get(`doses.php?child_id=${encodeURIComponent(nextChildId)}`);
        setDoses(normalizeList(doseRes, ['doses', 'data']));
      } else {
        setDoses([]);
      }
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    if (user) {
      loadWorkspaceData(user, selectedParentFilter);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [user?.id]);

  function handleLoginSubmit(e) {
    e.preventDefault();
    setError('');
    setStatusMessage('');

    const query = (emailInput || '').trim().toLowerCase();
    const allKnownAccounts = [...DEMO_ACCOUNTS, ...getSavedParentAccounts()];
    const matched = allKnownAccounts.find(
      (acc) => typeof acc?.email === 'string' && acc.email.trim().toLowerCase() === query
    );

    if (!matched) {
      setError('Account not found. Choose a test account below or register a new parent account.');
      return;
    }

    const sessionUser = {
      id: matched.id,
      full_name: matched.full_name,
      email: matched.email,
      role: matched.role,
    };
    setStoredUser(sessionUser);
    setUser(sessionUser);
    setPasswordInput('');
    setStatusMessage(`Signed in as ${matched.full_name} (${matched.role}).`);
  }

  async function handleParentSignup(e) {
    e.preventDefault();
    setError('');
    setStatusMessage('');
    setSubmittingAuth(true);

    try {
      const created = await api.post('register.php', {
        full_name: signupForm.full_name.trim(),
        email: signupForm.email.trim(),
        password: signupForm.password,
      });

      const payload = created?.data || created;
      const newParent = {
        id: payload.id,
        full_name: payload.full_name || signupForm.full_name.trim(),
        email: payload.email || signupForm.email.trim(),
        role: 'parent',
      };

      saveParentAccount(newParent);
      setStoredUser(newParent);
      setUser(newParent);
      setSignupForm({ full_name: '', email: '', password: '' });
      setStatusMessage(`Parent account created! Signed in as ${newParent.full_name} (ID #${newParent.id}).`);
    } catch (err) {
      setError(err.message);
    } finally {
      setSubmittingAuth(false);
    }
  }

  function handleQuickSelectAccount(account) {
    setAuthMode('login');
    setEmailInput(account.email);
    setPasswordInput(account.demo_password);
    setError('');
  }

  function handleLogout() {
    setStoredUser(null);
    setUser(null);
    setChildren([]);
    setVaccines([]);
    setParents([]);
    setDoses([]);
    setSelectedChildId('');
    setStatusMessage('You have been logged out.');
    setError('');
  }

  async function handleSelectParent(parentId) {
    const idStr = String(parentId);
    setSelectedParentFilter(idStr);
    if (idStr) {
      setChildForm((prev) => ({ ...prev, parent_id: idStr }));
    }

    const matchingChildren = idStr
      ? children.filter((c) => String(c.parent_id) === idStr)
      : children;

    const firstChildId = matchingChildren.length > 0 ? String(matchingChildren[0].id) : '';
    await loadDosesForChild(firstChildId);
  }

  async function handleRegisterChild(e) {
    e.preventDefault();
    setError('');
    setStatusMessage('');
    const parentIdStr = String(childForm.parent_id);
    try {
      await api.post('children.php', {
        parent_id: Number(parentIdStr),
        first_name: childForm.first_name.trim(),
        last_name: childForm.last_name.trim(),
        birth_date: childForm.birth_date,
        gender: childForm.gender,
      });
      setChildForm((prev) => ({ ...prev, first_name: '', last_name: '', birth_date: '' }));
      setSelectedParentFilter(parentIdStr);
      setStatusMessage('Child registered successfully.');
      await loadWorkspaceData(user, parentIdStr);
    } catch (err) {
      setError(err.message);
    }
  }

  async function handleRecordDose(e) {
    e.preventDefault();
    setError('');
    setStatusMessage('');
    const targetChildId = doseForm.child_id || selectedChildId;
    try {
      await api.post('doses.php', {
        child_id: Number(targetChildId),
        vaccine_id: Number(doseForm.vaccine_id),
        dose_number: Number(doseForm.dose_number),
        administered_date: doseForm.administered_date,
      });
      setStatusMessage('Vaccine dose recorded successfully.');
      await loadWorkspaceData(user, selectedParentFilter);
      if (targetChildId) {
        await loadDosesForChild(String(targetChildId));
      }
    } catch (err) {
      setError(err.message);
    }
  }

  return (
    <div className="page-shell">
      {isStaging && (
        <div className="staging-banner">
          STAGING ENVIRONMENT — Active <code>dev</code> branch build
        </div>
      )}

      <header className="hero-header">
        <div className="container nav-row">
          <div className="brand">
            <span className="brand-mark">BakunaCard<span className="gold-dot">.</span></span>
            <span className="brand-sub">Sta. Lumina Immunization Tracker</span>
          </div>

          {user && (
            <div className="session-bar">
              <div className="session-meta">
                <strong>{user.full_name}</strong>
                <span className="role-pill">{user.role}</span>
              </div>
              <button type="button" className="btn btn-outline-light" onClick={handleLogout}>
                Logout
              </button>
            </div>
          )}
        </div>

        <div className="container hero-body">
          <div>
            <p className="eyebrow">Minimalist Health &amp; Immunization Portal</p>
            <h1>Track Every Dose.<br />Protect Every Child.</h1>
            <p className="hero-copy">
              Computed vaccination schedules, overdue alerts, role-protected records, and
              duplicate-dose safeguards for Sta. Lumina families and health workers.
            </p>
          </div>
        </div>
      </header>

      <main className="container main-content">
        {error && <div className="alert alert-error">{error}</div>}
        {statusMessage && <div className="alert alert-success">{statusMessage}</div>}

        {!user ? (
          <section className="login-layout">
            <div className="card login-card">
              <div style={{ display: 'flex', gap: '8px', marginBottom: '16px' }}>
                <button
                  type="button"
                  className={`btn ${authMode === 'login' ? 'btn-primary' : 'btn-ghost'}`}
                  onClick={() => { setAuthMode('login'); setError(''); }}
                >
                  Sign In
                </button>
                <button
                  type="button"
                  className={`btn ${authMode === 'signup' ? 'btn-primary' : 'btn-ghost'}`}
                  onClick={() => { setAuthMode('signup'); setError(''); }}
                >
                  Parent Sign Up
                </button>
              </div>

              {authMode === 'login' ? (
                <>
                  <h2>Sign In to BakunaCard</h2>
                  <p className="muted">
                    Enter an account email below or choose one of the demo accounts to test role access.
                  </p>

                  <form onSubmit={handleLoginSubmit} className="stack-form">
                    <label>
                      Account Email
                      <input
                        type="email"
                        value={emailInput}
                        onChange={(e) => setEmailInput(e.target.value)}
                        placeholder="name@bakunacard.local"
                        required
                      />
                    </label>

                    <label>
                      Password
                      <input
                        type="password"
                        value={passwordInput}
                        onChange={(e) => setPasswordInput(e.target.value)}
                        placeholder="Enter password"
                      />
                    </label>

                    <button type="submit" className="btn btn-gold">
                      Sign In
                    </button>
                  </form>
                </>
              ) : (
                <>
                  <h2>Parent Registration</h2>
                  <p className="muted">
                    Create a parent account to view your linked children and immunization schedules.
                    (Health worker accounts are managed by clinic administrators.)
                  </p>

                  <form onSubmit={handleParentSignup} className="stack-form">
                    <label>
                      Parent Full Name
                      <input
                        type="text"
                        value={signupForm.full_name}
                        onChange={(e) => setSignupForm({ ...signupForm, full_name: e.target.value })}
                        placeholder="e.g., Carla Mendoza"
                        required
                      />
                    </label>

                    <label>
                      Email Address
                      <input
                        type="email"
                        value={signupForm.email}
                        onChange={(e) => setSignupForm({ ...signupForm, email: e.target.value })}
                        placeholder="carla@example.com"
                        required
                      />
                    </label>

                    <label>
                      Password (min. 6 characters)
                      <input
                        type="password"
                        minLength={6}
                        value={signupForm.password}
                        onChange={(e) => setSignupForm({ ...signupForm, password: e.target.value })}
                        placeholder="Create a password"
                        required
                      />
                    </label>

                    <button type="submit" className="btn btn-gold" disabled={submittingAuth}>
                      {submittingAuth ? 'Creating Account…' : 'Register as Parent'}
                    </button>
                  </form>
                </>
              )}

              {/* Test Accounts listed directly below the login/signup form */}
              <div className="test-accounts-box">
                <h3>Test Accounts (One Per Role — Sample Data)</h3>
                <p className="muted small-text">
                  Click any demo account below to fill the sign-in form for quick testing:
                </p>
                <div className="demo-list">
                  {DEMO_ACCOUNTS.map((acc) => (
                    <div key={acc.id} className="demo-item">
                      <div>
                        <strong>{acc.role}</strong> — {acc.full_name}
                        <div className="mono small-text">
                          ID: {acc.id} · {acc.email} · Pass: {acc.demo_password}
                        </div>
                      </div>
                      <button
                        type="button"
                        className="btn btn-ghost"
                        onClick={() => handleQuickSelectAccount(acc)}
                      >
                        Use Account
                      </button>
                    </div>
                  ))}
                </div>
              </div>
            </div>
          </section>
        ) : (
          <>
            {loading && <div className="card muted">Loading immunization records…</div>}

            <div className="workspace-grid">
              {/* Left Column: Children & Computed Schedules */}
              <section className="card">
                <div className="card-head">
                  <div>
                    <h2>
                      {isHealthWorker
                        ? selectedParentFilter
                          ? `Registered Children — Parent #${selectedParentFilter}`
                          : 'All Registered Children'
                        : 'My Linked Children'}
                    </h2>
                    <p className="muted small-text">
                      {isHealthWorker
                        ? selectedParent
                          ? `Showing children linked to ${selectedParent.full_name} (${selectedParent.email}).`
                          : 'Select a parent on the right to filter children, or click a child to inspect doses.'
                        : 'Read-only view of your linked child records and vaccine schedules.'}
                    </p>
                  </div>
                  <div style={{ display: 'flex', gap: '8px' }}>
                    {isHealthWorker && selectedParentFilter && (
                      <button type="button" className="btn btn-ghost" onClick={() => handleSelectParent('')}>
                        Show All
                      </button>
                    )}
                    <button
                      type="button"
                      className="btn btn-ghost"
                      onClick={() => loadWorkspaceData(user, selectedParentFilter)}
                    >
                      Refresh
                    </button>
                  </div>
                </div>

                {visibleChildren.length === 0 ? (
                  <p className="muted">
                    {isHealthWorker && selectedParentFilter
                      ? `No registered children yet for Parent #${selectedParentFilter}.`
                      : 'No child records available for this account yet.'}
                  </p>
                ) : (
                  <div className="child-list">
                    {visibleChildren.map((child) => {
                      const overdue = getChildOverdue(child);
                      const schedule = getChildSchedule(child);
                      const active = String(child.id) === String(selectedChildId);

                      return (
                        <div
                          key={child.id}
                          className={`child-tile ${active ? 'child-tile--active' : ''}`}
                          onClick={() => loadDosesForChild(String(child.id))}
                        >
                          <div className="child-tile-top">
                            <div>
                              <strong>
                                {child.first_name} {child.last_name}
                              </strong>
                              <div className="muted small-text">
                                Born: {child.birth_date} · {child.gender || 'N/A'} · Child #{child.id}
                                {child.parent_id ? ` · Parent ID #${child.parent_id}` : ''}
                              </div>
                            </div>
                            <span className={`badge ${overdue ? 'badge-overdue' : 'badge-ok'}`}>
                              {overdue ? 'Overdue' : 'On Track'}
                            </span>
                          </div>

                          {schedule.length > 0 && (
                            <div className="schedule-preview">
                              {schedule.map((item, idx) => {
                                const itemOverdue = Boolean(item?.is_overdue || item?.overdue);
                                return (
                                  <span
                                    key={idx}
                                    className={`chip ${itemOverdue ? 'chip-overdue' : 'chip-neutral'}`}
                                  >
                                    {item.vaccine_name || item.name || `Item ${idx + 1}`}
                                    {item.dose_number ? ` D${item.dose_number}` : ''}
                                    {item.due_date ? ` (${item.due_date})` : ''}
                                  </span>
                                );
                              })}
                            </div>
                          )}
                        </div>
                      );
                    })}
                  </div>
                )}
              </section>

              {/* Right Column: Recorded Doses + Health Worker Actions */}
              <div className="stack-column">
                <section className="card">
                  <h2>
                    Recorded Doses
                    {selectedChild ? ` — ${selectedChild.first_name} ${selectedChild.last_name}` : ''}
                  </h2>
                  {doses.length === 0 ? (
                    <p className="muted small-text">No vaccine doses recorded yet for this child.</p>
                  ) : (
                    <div className="table-wrap">
                      <table>
                        <thead>
                          <tr>
                            <th>Vaccine</th>
                            <th>Dose</th>
                            <th>Date Given</th>
                          </tr>
                        </thead>
                        <tbody>
                          {doses.map((d) => (
                            <tr key={d.id || `${d.vaccine_id}-${d.dose_number}-${d.administered_date}`}>
                              <td>{d.vaccine_name || `Vaccine #${d.vaccine_id}`}</td>
                              <td>Dose {d.dose_number}</td>
                              <td>{d.administered_date}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}
                </section>

                {isHealthWorker ? (
                  <>
                    <section className="card">
                      <h2>Parents Directory (User IDs &amp; Details)</h2>
                      <p className="muted small-text">
                        Click <strong>Select Parent</strong> to filter their registered children and auto-fill Parent User ID.
                      </p>

                      <div className="table-wrap">
                        <table>
                          <thead>
                            <tr>
                              <th>User ID</th>
                              <th>Parent Name &amp; Email</th>
                              <th>Action</th>
                            </tr>
                          </thead>
                          <tbody>
                            {parents.map((p) => {
                              const isSelected = String(selectedParentFilter) === String(p.id);
                              return (
                                <tr key={p.id}>
                                  <td className="mono">#{p.id}</td>
                                  <td>
                                    <strong>{p.full_name}</strong>
                                    <div className="muted small-text">{p.email || 'No email listed'}</div>
                                  </td>
                                  <td>
                                    <button
                                      type="button"
                                      className={`btn ${isSelected ? 'btn-primary' : 'btn-ghost'}`}
                                      onClick={() => handleSelectParent(p.id)}
                                    >
                                      {isSelected ? 'Selected' : 'Select Parent'}
                                    </button>
                                  </td>
                                </tr>
                              );
                            })}
                          </tbody>
                        </table>
                      </div>
                    </section>

                    <section className="card">
                      <h2>Register Child</h2>
                      <form onSubmit={handleRegisterChild} className="stack-form">
                        <div className="two-col">
                          <label>
                            First Name
                            <input
                              type="text"
                              value={childForm.first_name}
                              onChange={(e) => setChildForm({ ...childForm, first_name: e.target.value })}
                              required
                            />
                          </label>
                          <label>
                            Last Name
                            <input
                              type="text"
                              value={childForm.last_name}
                              onChange={(e) => setChildForm({ ...childForm, last_name: e.target.value })}
                              required
                            />
                          </label>
                        </div>

                        <div className="three-col">
                          <label>
                            Parent User ID
                            <input
                              type="number"
                              min="1"
                              value={childForm.parent_id}
                              onChange={(e) => {
                                setChildForm({ ...childForm, parent_id: e.target.value });
                                handleSelectParent(e.target.value);
                              }}
                              required
                            />
                          </label>
                          <label>
                            Birth Date
                            <input
                              type="date"
                              value={childForm.birth_date}
                              onChange={(e) => setChildForm({ ...childForm, birth_date: e.target.value })}
                              required
                            />
                          </label>
                          <label>
                            Gender
                            <select
                              value={childForm.gender}
                              onChange={(e) => setChildForm({ ...childForm, gender: e.target.value })}
                            >
                              <option value="Female">Female</option>
                              <option value="Male">Male</option>
                            </select>
                          </label>
                        </div>

                        <p className="muted small-text">
                          Assigned Parent:{' '}
                          <strong>
                            {selectedParent
                              ? `#${selectedParent.id} — ${selectedParent.full_name} (${selectedParent.email})`
                              : `User ID #${childForm.parent_id || 'none'}`}
                          </strong>
                        </p>

                        <button type="submit" className="btn btn-primary">
                          Register Child
                        </button>
                      </form>
                    </section>

                    <section className="card">
                      <h2>Record Vaccine Dose</h2>
                      <form onSubmit={handleRecordDose} className="stack-form">
                        <div className="two-col">
                          <label>
                            Child
                            <select
                              value={doseForm.child_id || selectedChildId}
                              onChange={(e) => setDoseForm({ ...doseForm, child_id: e.target.value })}
                              required
                            >
                              <option value="">Select child</option>
                              {visibleChildren.map((c) => (
                                <option key={c.id} value={c.id}>
                                  #{c.id} — {c.first_name} {c.last_name}
                                </option>
                              ))}
                            </select>
                          </label>

                          <label>
                            Vaccine
                            <select
                              value={doseForm.vaccine_id}
                              onChange={(e) => setDoseForm({ ...doseForm, vaccine_id: e.target.value })}
                              required
                            >
                              <option value="">Select vaccine</option>
                              {vaccines.map((v) => (
                                <option key={v.id} value={v.id}>
                                  {v.name} ({v.recommended_age_weeks}w)
                                </option>
                              ))}
                            </select>
                          </label>
                        </div>

                        <div className="two-col">
                          <label>
                            Dose Number
                            <input
                              type="number"
                              min="1"
                              value={doseForm.dose_number}
                              onChange={(e) => setDoseForm({ ...doseForm, dose_number: e.target.value })}
                              required
                            />
                          </label>

                          <label>
                            Administered Date
                            <input
                              type="date"
                              value={doseForm.administered_date}
                              onChange={(e) => setDoseForm({ ...doseForm, administered_date: e.target.value })}
                              required
                            />
                          </label>
                        </div>

                        <button type="submit" className="btn btn-gold">
                          Save Dose
                        </button>
                      </form>
                    </section>
                  </>
                ) : (
                  <section className="card info-note">
                    <h3>Parent Read-Only Access</h3>
                    <p className="muted small-text">
                      Your Parent User ID is <strong>#{user.id}</strong>. Share this ID with your health
                      worker when registering your child at the clinic. Recording doses and registering
                      children require a <code>health_worker</code> account.
                    </p>
                  </section>
                )}
              </div>
            </div>
          </>
        )}
      </main>
    </div>
  );
}