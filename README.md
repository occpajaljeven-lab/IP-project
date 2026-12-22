## My system: BakunaCard: Child Immunization Records

**Developer:** Jeven Pajal (BSIT-3D)

### The problem in my own words
Parents in Sta. Lumina frequently lose the paper baby books used to track infant vaccinations, leaving health workers unable to verify previous doses. This lack of reliable records leads to missed immunizations or dangerous repeated doses. BakunaCard replaces the paper trail with a secure digital platform that automatically computes vaccine schedules from birth dates and tracks immunization histories.

### Roles
| Role | What they can do |
| --- | --- |
| Health Worker | Register children, record vaccine doses with dates and staff attribution, and view lists of children with overdue doses. |
| Health Worker | View linked children's profiles, completed immunization history, and upcoming schedules; view-only access with no edit permissions. |

### Resources (my database tables)
| Resource | Fields |
| --- | --- |
| Children | id, parent_id, first_name, last_name, birth_date, gender, created_at |
| Vaccines | id, name, recommended_age_weeks, description, created_at |
| Doses | id, child_id, vaccine_id, dose_number, administered_date, health_worker_id, created_at |

### Key feature
The system automatically computes exact vaccine schedules based on the child's birth date and flags overdue immunizations while blocking duplicate dose entries. This validation must be enforced in PHP on the server side to secure business logic and prevent unauthorized frontend bypasses.

### Rules (who can do what)
- Only authenticated health workers can register new children and record vaccine administration.
- Parents can only access records belonging to their own linked children in read-only mode.
- A specific dose number for any vaccine cannot be recorded more than once for the same child.