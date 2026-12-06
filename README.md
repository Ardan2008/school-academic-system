# SASKANSA — School Academic Information System

<p align="center">
  <strong>A Centralized Platform for Smarter School Academic Management</strong>
</p>

<p align="center">
  A web-based academic information system designed to simplify school administration, support teaching and learning activities, and provide students with easy access to their academic information.
</p>

---

## About the Project

**SASKANSA** is a web-based School Academic Information System developed to help schools manage academic activities through a centralized and integrated platform.

The system connects administrators, teachers, and students in one application, making academic information easier to manage, access, and monitor.

Instead of handling academic activities through separate processes, SASKANSA provides a unified environment for managing student records, teacher assignments, class schedules, learning materials, assignments, grades, and academic reports.

The project focuses on usability, accessibility, and an organized user experience to make everyday academic activities more efficient.

## Key Features

SASKANSA provides features tailored to the responsibilities of each user role.

### 1. Administrator

The Administrator manages the school's academic data and overall system operations.

- **Dashboard** — View an overview of school academic information.
- **User Management** — Manage administrator, teacher, and student accounts.
- **Access Control** — Manage user roles and account permissions.
- **Teacher Management** — Manage teacher information and teaching assignments.
- **Student Management** — Manage student records and class information.
- **Subject Management** — Organize and maintain school subjects.
- **Class Management** — Manage academic classes and departments.
- **Teaching Schedules** — Organize teacher schedules and teaching assignments.
- **Lesson Schedules** — Manage class schedules, room assignments, and publication status.
- **Academic Reports** — Monitor academic performance, class averages, subject averages, and learning completion.
- **Database Backup** — Manage database backup operations.
- **Activity Monitoring** — Review recorded system activities.
- **Password Reset Requests** — Manage password reset requests from users.

### 2. Teacher

The Teacher role supports teaching and learning activities, allowing teachers to manage their assigned classes and academic responsibilities.

- **Dashboard** — View relevant teaching information.
- **Teaching Assignments** — Access assigned subjects and classes.
- **Class Management** — View information about assigned classes.
- **Assignments** — Create, edit, manage, and review student assignments.
- **Assignment Submissions** — Review submitted student work and uploaded files.
- **Learning Materials** — Create and distribute learning materials to students.
- **Grade Management** — Manage and record student academic grades.
- **Teaching Schedule** — View assigned teaching schedules.
- **Profile Management** — Update personal information and profile photo.

### 3. Student

The Student role provides access to academic information and learning activities.

- **Dashboard** — View personal academic information and relevant updates.
- **Class Schedule** — Access the published class schedule.
- **Assignments** — View assignment details and deadlines.
- **Assignment Submission** — Submit assignments through file uploads and optional notes.
- **Learning Materials** — Access learning materials provided by teachers.
- **Academic Grades** — View recorded academic results.
- **Report Card** — View and export academic report cards as PDF files.
- **Profile Management** — Manage personal information and profile photo.

## User Roles and Access

SASKANSA uses role-based access control to ensure that each user can access features according to their responsibilities.

| Role | Main Responsibility |
|---|---|
| Administrator | Manage school data, user accounts, academic operations, and system activities. |
| Teacher | Manage teaching activities, assignments, learning materials, and student grades. |
| Student | Access academic information, learning materials, assignments, and report cards. |

## Technology Stack

SASKANSA is built using a modern web development stack.

- **Backend:** Laravel
- **Programming Language:** PHP
- **Frontend:** Blade, HTML, CSS, and JavaScript
- **Database:** Configured through Laravel's database environment settings
- **Dependency Management:** Composer and NPM
- **Version Control:** Git and GitHub

> The exact package versions and additional frontend or database dependencies are defined in the project's configuration files.

## Getting Started

Follow these instructions to set up SASKANSA on your local development environment.

### Prerequisites

Make sure you have installed:

- PHP and the required PHP extensions for the project.
- Composer
- Node.js and NPM
- A supported database configured for Laravel.
- Git

### Installation

**1. Clone the repository**

```bash
git clone https://github.com/Ardan2008/school-academic-system.git
```

**2. Navigate to the project directory**

```bash
cd school-academic-system
```

**3. Install PHP dependencies**

```bash
composer install
```

**4. Create the environment configuration**

```bash
cp .env.example .env
```

On Windows PowerShell, you can use:

```powershell
Copy-Item .env.example .env
```

**5. Generate the application key**

```bash
php artisan key:generate
```

**6. Configure the database**

Open the `.env` file and configure your database connection:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_database_name
DB_USERNAME=your_database_username
DB_PASSWORD=your_database_password
```

Replace the example values with your actual database configuration.

**7. Run database migrations**

```bash
php artisan migrate
```

**8. Install frontend dependencies**

```bash
npm install
```

**9. Build frontend assets**

```bash
npm run build
```

**10. Start the development server**

```bash
php artisan serve
```

Open the application in your browser:

```text
http://127.0.0.1:8000
```

## Project Structure

SASKANSA follows Laravel's application structure.

| Directory | Description |
|---|---|
| `app/` | Application logic, models, and other core components. |
| `bootstrap/` | Application bootstrapping files. |
| `config/` | Application configuration files. |
| `database/` | Database migrations, factories, and seeders. |
| `public/` | Publicly accessible assets and entry point. |
| `resources/` | Views, frontend assets, and application resources. |
| `routes/` | Application route definitions. |
| `storage/` | Logs, cached files, and generated application files. |
| `tests/` | Automated application tests. |

## Development Workflow

This project uses Git for version control and maintains three main branches:

- `main` — Main project branch.
- `backend` — Backend development branch.
- `frontend` — Frontend development branch.

To switch to a development branch:

```bash
git switch backend
```

After completing and testing your changes, commit them with a descriptive message:

```bash
git add .
git commit -m "Describe your changes"
git push origin backend
```

Keep the other branches synchronized when the changes are ready to be shared.

## Project Goals

SASKANSA aims to:

- Centralize school academic information in one platform.
- Simplify administrative and academic management.
- Improve communication between administrators, teachers, and students.
- Make learning materials and assignments easier to distribute and access.
- Provide organized and accessible academic records.
- Deliver a consistent, responsive, and user-friendly interface.

## Future Development

SASKANSA is an evolving project. Future improvements may include additional academic management capabilities, performance optimization, usability enhancements, and further system integration.

## Contributing

Contributions, suggestions, and feedback are welcome.

If you would like to contribute:

1. Fork the repository.
2. Create a new feature branch.
3. Implement your changes.
4. Test your changes.
5. Submit a pull request with a clear description.

Please keep contributions focused, maintain existing coding conventions, and avoid introducing unintended changes to unrelated features.

## License

This project currently uses the license specified in the repository. Please refer to the repository's license file for licensing information.

---

<p align="center">
  <strong>SASKANSA</strong><br>
  Making School Academic Management More Organized, Connected, and Accessible.
</p>