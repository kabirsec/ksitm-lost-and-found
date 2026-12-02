# KSITM Lost and Found

A web-based Lost and Found Management System developed for **Katsina State Institute of Technology and Management (KSITM)**.

The system provides a centralized platform where students can report lost or found items, search for reported belongings, communicate directly with other users, and coordinate the return of recovered items.

---

## Project Overview

Losing personal belongings within an institution can be stressful. Students may not know where to report missing items, how to find recovered belongings, or how to contact someone who has found their property.

Traditional methods of reporting lost items can also make information difficult to organize and share.

**KSITM Lost and Found** addresses these challenges by providing a centralized digital platform for reporting, discovering, and recovering lost belongings within the institution.

## Problem Statement

The project addresses the following challenges:

- Lack of a centralized platform for reporting lost and found items.
- Difficulty finding information about recovered belongings.
- Delays in connecting owners with people who find their belongings.
- Poor organization and tracking of lost and found reports.
- Difficulty communicating and coordinating the return of recovered items.
- Limited access to information about reported belongings.

## Aim and Objectives

The main aim is to develop a web-based system that improves the reporting, discovery, communication, and recovery of lost and found belongings within KSITM.

### Objectives

- Provide a centralized platform for lost and found reports.
- Allow students to report lost and found items.
- Enable users to search and filter reported items.
- Provide direct communication between item owners and other users.
- Support coordination and confirmation of item returns.
- Provide administrative tools for managing the platform.

## Main Features

### 1. User Registration and Authentication
- Student account registration.
- Login and logout.
- Password hashing.
- Forgot Password and password reset through email.

### 2. Lost and Found Reports
- Submit lost item reports.
- Submit found item reports.
- Add item titles, descriptions, categories, locations, dates, and images.
- Browse available reports.
- View detailed information about reported items.

### 3. Search and Filtering
- Search for reported items.
- Filter reports by item type.
- Filter reports by category.
- Browse lost and found items separately.

### 4. Personal Report Management
- View personal reports.
- Edit reports.
- Pin reports.
- Archive reports.
- Delete reports.

### 5. Direct In-App Communication
- Item owners and interested users can communicate through private in-app conversations.
- Users can send and receive messages.
- Inbox displays conversations.
- Unread message counts are supported.
- Conversations are associated with reported items.

### 6. Item Return Confirmation
- Both the owner and the other participant can confirm that an item has been returned.
- The conversation is marked as returned after both parties confirm.
- The associated item status is updated.

### 7. Administration
- Administrative dashboard.
- Administrative access based on user roles.
- Administrative tools for managing the platform.

Reports are visible without requiring prior administrator approval. The administrator does not mediate private conversations or item-return confirmations.

---

## User Roles

| Role | Description |
|---|---|
| Student | Registers, logs in, reports items, searches reports, manages personal reports, and communicates with other users. |
| Admin | Accesses administrative tools for managing the platform. |

Private conversation messages are intended for the conversation participants, not for display on the general administration dashboard.

## Technology Stack

| Technology | Purpose |
|---|---|
| HTML5 | Web page structure |
| CSS3 | Styling and responsive interface |
| JavaScript | Client-side interactions |
| PHP | Server-side application logic |
| MySQL / MariaDB | Database management |
| PDO | Database access |
| Composer | PHP dependency management |
| PHPMailer | Email delivery |

## Database Structure

The project uses six main database tables:

| Table | Purpose |
|---|---|
| users | Stores user accounts and roles. |
| categories | Stores item categories. |
| items | Stores lost and found reports. |
| conversations | Stores conversations and return confirmation information. |
| messages | Stores private conversation messages. |
| password_resets | Stores hashed password-reset tokens and their expiry information. |

The database schema is available at:

`database/schema.sql`

**Important:** The schema is intended for setting up a new database. Review the SQL file before running it against any existing database.

## Project Structure

```text
ksitm-lost-and-found/
│
├── app/
│   ├── config/
│   ├── helpers/
│   └── middleware/
│
├── database/
│   └── schema.sql
│
├── deploy/
│   └── nginx.conf
│
├── public/
│   ├── admin/
│   ├── assets/
│   ├── errors/
│   └── PHP application pages
│
├── storage/
│   ├── logs/
│   └── uploads/
│
├── .env.example
├── .gitignore
├── composer.json
├── composer.lock
└── README.md
```

## Requirements

Before installation, ensure that you have:

- PHP 8.1 or later.
- MySQL or MariaDB.
- Composer.
- A web server such as Apache or Nginx.
- PHP extensions required by PDO MySQL and PHPMailer.

## Installation Guide

### 1. Clone the Repository

```bash
git clone https://github.com/USERNAME/ksitm-lost-and-found.git

cd ksitm-lost-and-found
```

Replace `USERNAME` with the GitHub account that hosts the repository.

### 2. Install Dependencies

```bash
composer install
```

### 3. Configure Environment Variables

Create your local environment file:

```bash
cp .env.example .env
```

Edit `.env` and configure the application, database, and email settings.

Example:

```ini
APP_NAME="KSITM Lost and Found"
APP_ENV=development
APP_DEBUG=true
APP_URL=http://127.0.0.1:8080

DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=ksitm_lost_found
DB_USER=root
DB_PASSWORD=

MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=
MAIL_FROM_NAME="KSITM Lost and Found"
```

The application loads the `.env` file through its application configuration.

**Never upload your actual `.env` file, database password, Gmail App Password, or other credentials to GitHub.**

### 4. Create the Database

Create a new database:

```sql
CREATE DATABASE ksitm_lost_found
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;
```

### 5. Import the Database Schema

For a new, empty database, run:

```bash
mariadb -u root -p ksitm_lost_found < database/schema.sql
```

Alternatively, use the MySQL client:

```bash
mysql -u root -p ksitm_lost_found < database/schema.sql
```

Use the database credentials configured in your `.env` file.

Do not import the installation schema into a database containing important existing data without first reviewing the schema and taking a backup.

### 6. Configure Email

To enable Forgot Password email delivery:

- Configure the SMTP settings in `.env`.
- For Gmail, use a Google App Password where required.
- Keep all email credentials private.
- Do not commit `.env` to version control.

### 7. Prepare Storage Directories

Ensure the application has the required storage directories:

```bash
mkdir -p storage/logs
mkdir -p storage/uploads
```

Configure appropriate write permissions for the web server account.

### 8. Configure the Web Server

Set the web server document root to the project's `public/` directory.

Do not expose the project root, `.env`, database backups, or application configuration files directly to the public web.

For production deployments:

- Enable HTTPS.
- Set `APP_ENV=production`.
- Set `APP_DEBUG=false`.
- Use a dedicated database user with appropriate permissions.
- Configure secure file permissions.
- Adjust the server configuration to match the hosting environment.

## Security Features

The application includes several security measures:

- Password hashing using PHP password-hashing functions.
- PDO prepared statements for database queries.
- Output escaping using `htmlspecialchars()`.
- CSRF token validation on protected form submissions.
- Session-based authentication.
- Authorization checks for protected resources.
- Secure password-reset tokens stored as hashes.
- Password-reset token expiry and one-time use.
- Security-related HTTP response headers.
- Protection of environment files and sensitive files through deployment configuration.

These features are implemented in different parts of the application. This list does not mean that every possible vulnerability has been eliminated or that a complete independent security audit has been performed.

## Application Workflow

1. A student creates an account and logs in.
2. The student submits a lost or found item report.
3. Reports become available for other users to browse.
4. A user finds a relevant report.
5. The users communicate through the private in-app chat.
6. They coordinate the recovery and return of the item.
7. Both participants confirm the return.
8. The system updates the return status after both confirmations.

## Design

The interface uses the institution's primary colors:

- Orange
- Navy Blue
- White
- Black

The design aims to provide a clear and accessible experience for students and administrators.

## Limitations and Future Improvements

Possible future improvements include:

- Mobile application support.
- Advanced item-matching functionality.
- Improved notification services.
- More detailed reporting and analytics.
- Additional accessibility improvements.
- Further security testing and independent review.

These are potential improvements and should not be interpreted as features that are already implemented.

## Contributing

Contributions, suggestions, and improvements are welcome.

Before submitting changes:

1. Review the existing project structure.
2. Test changes locally.
3. Avoid committing passwords, credentials, uploaded private files, or database backups.
4. Provide a clear description of the changes.

## License

No open-source license has currently been specified for this project. Contact the project owner before redistributing or reusing the source code.

## Acknowledgement

Developed for **Katsina State Institute of Technology and Management (KSITM)** to support a more organized and accessible way of reporting and recovering lost belongings.

---

**Project Name:** KSITM Lost and Found

**Institution:** Katsina State Institute of Technology and Management

**Project Type:** Web-Based Lost and Found Management System
