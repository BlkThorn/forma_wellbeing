\# Forma Wellbeing — 3-Tier Physical Wellbeing Platform 

\*\*Forma Wellbeing\*\* is a full-stack, responsive web application engineered to connect Personal Trainers (PTs) and active clients within a secure, database-driven environment. Built strictly framework-free, the platform demonstrates a classic \*\*3-Tier Web Architecture\*\* cleanly isolating client-side presentation, server-side business logic, and persistent relational data storage. 

\*"Form before weight; consistency over intensity"\* 
--- 
## 🌟 Key Features 
\* \*\*Client Portal (\`My Regime\`):\*\* Interactive workout calendar, movement self-scheduling, real-time session completion tracking, weekly progress metrics, and educational articles. 
\* \*\*PT / Admin Portal:\*\* Executive dashboard, client program template assignment, multi-parameter exercise catalog CRUD management, routine group builder, and blog article publishing. 
\* \*\*Security and Authentication:\*\* PDO prepared statements preventing SQL injection, BCrypt password hashing (\`password\_hash\` / \`password\_verify\`), session ID regeneration, Role-Based Access Control (RBAC) middleware, and XSS output encoding (\`htmlspecialchars\`). 
\* \*\*Asynchronous REST API:\*\* Background JSON pipeline using the ES6+ JavaScript Fetch API (\`api\_update\_activity.php\`) for dynamic DOM state mutations without page reloads. 
--- 
## 🛠️ Tech Stack 
\* \*\*Frontend:\*\* Standard-compliant HTML5, CSS3 (Figma design tokens, dark mode), Vanilla ES6+ JavaScript (Fetch API). 
\* \*\*Backend:\*\* PHP 8.x (PDO Database Abstraction, RBAC Session Guards). 
\* \*\*Database:\*\* MariaDB / MySQL (Normalized 3NF relational schema, foreign key constraints, ACID transactions).
