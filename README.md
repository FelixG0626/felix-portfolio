# Felix Portfolio

Source for [Felix G's portfolio](https://felix-g.unaux.com/), intended for [ProFreeHost](https://profreehost.com/account/). Visitors can browse published projects. The owner can sign in at `/?admin` to publish a title, description, optional external link, and optional cover image, or remove a project.

## Set up

1. Use PHP 8.1 or later with PDO MySQL and mbstring. Create a MySQL database in ProFreeHost and import `schema.sql` through phpMyAdmin.
2. Copy `config.example.php` to `config.php` and enter the database settings shown in the control panel. Use the database host shown there.
3. Generate a password hash on your own machine. Use a strong, unique password of up to 72 bytes.

   ```sh
   php -r '$password = rtrim(fgets(STDIN), "\r\n"); echo password_hash($password, PASSWORD_DEFAULT), PHP_EOL;'
   ```

   Type the password into standard input when prompted by the running terminal, press Enter, and copy the resulting hash into the single-quoted `admin_hash` value in `config.php`. Keep the hash and database credentials out of Git.
4. Upload `public/index.php`, `public/style.css`, and `public/.htaccess` into the domain's `htdocs` directory. On ProFreeHost, put `config.php` beside `index.php` and retain the direct-request guard from the example. The Apache rules block direct access to the configuration file. Verify that `/config.php` returns an access error before adding credentials. Keep the SQL file and example configuration on your computer.
5. Verify the domain has a trusted HTTPS certificate and open `https://felix-g.unaux.com/?admin`. Sign in and publish a project. Cover images are stored in MySQL, so export the database to back up published projects.

## Local preview

With the same schema imported into a local MySQL database and `config.php` pointing to it, run `php -S 127.0.0.1:8000 -t public`. The admin permits loopback HTTP only on PHP's local development server.
