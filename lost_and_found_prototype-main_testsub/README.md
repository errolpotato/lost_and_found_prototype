Lost and Found Item Tracking System - Prototype (PHP + MySQL)

Contents:
- public/             => web-accessible PHP files (index, login, admin, add_item, claim)
- inc/                => include files (db connection, auth helpers)
- styles/             => CSS
- sql/schema.sql      => Database schema and sample data
- context.dot         => Graphviz DOT file (Context Diagram)
- context_ascii.txt   => ASCII diagram (entities, processes, data stores)
- README.md            => This file

Quick setup (development):
1. Install PHP (>=7.4), Composer (optional), and MySQL/MariaDB.
2. Create a database, e.g. 'lostfound_db' and a DB user.
   mysql> CREATE DATABASE lostfound_db;
   mysql> CREATE USER 'lf_user'@'localhost' IDENTIFIED BY 'lf_pass';
   mysql> GRANT ALL PRIVILEGES ON lostfound_db.* TO 'lf_user'@'localhost';
3. Import the schema: 
   mysql -u lf_user -p lostfound_db < sql/schema.sql
4. Edit inc/db.php with your DB credentials.
5. Place the project in your web server root (e.g., /var/www/html/lost_and_found_prototype/public).
6. Ensure 'public' is web root or route accordingly. Visit http://localhost/lost_and_found_prototype/public/

Default admin account (for testing):
- username: admin
- password: admin123

Notes:
- This is a simple prototype for demonstration and does not include production features 
  like CSRF protection, strong password hashing, file storage hardening, or input sanitization.
- You should secure uploads, use HTTPS, and improve authentication for production use.
