# SOC_Platform
Symfony-based SOC ticketing platform for cybersecurity incident management and investigation.

## Local setup

The checked-in `.env` defaults to PostgreSQL. For XAMPP's MariaDB/MySQL, start the **MySQL** module in XAMPP and create an ignored `.env.local` file in the project root with your local connection settings. Example for XAMPP's default `root` user with no password:

```dotenv
DATABASE_URL="mysql://root:@127.0.0.1:3306/nexbloc_soc?serverVersion=mariadb-10.4.32&charset=utf8mb4"
```

Adjust the username, password, and MariaDB version to match your XAMPP installation. Never commit `.env.local` or database credentials. Install dependencies, create the database, and apply the migrations:

```powershell
composer install
php bin\console doctrine:database:create --if-not-exists
php bin\console doctrine:migrations:migrate --no-interaction
```

The migrations create the schema, default incident categories, and account activation state. Do not import another developer's database dump. Create your own initial administrator after migrating:

```powershell
php bin\console app:administrator:create
```

The command prompts for the administrator's email, first name, last name, and password twice. Password entry is hidden, the password is hashed before storage, and the command refuses to create another administrator if one already exists. Use the email and password you chose to sign in at `/login`.

After signing in, administrators land on the `/admin` control center, where they can manage account details and access, disable or enable accounts, delete accounts without incident/audit history, and generate analyst invitations. Accounts with recorded history must be disabled rather than deleted. Administrators cannot disable or delete their own account or remove the last active administrator. The `/admin/onboarding-tokens` URL remains available as an alias. Invite plaintext is displayed once; only its hash is stored. Registration also rejects tokens that would grant administrator access.

Do not issue invite tokens from the command line. The administrator bootstrap command refuses to create another administrator when one already exists.

## Tests

The test environment uses a local SQLite database and does not require XAMPP or PostgreSQL:

```powershell
php bin/phpunit
```
