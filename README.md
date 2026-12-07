# iFind QCU

Lost and found system for Quezon City University. It is a PHP 8.2 JSON API over MySQL (XAMPP's MariaDB), with a plain HTML, CSS and JavaScript front end.

## Try it on your PC

You need two things installed first:
- **XAMPP** at `C:\xampp` (with PHP 8.2)
- **Node.js** (only used to run the short commands below, so there is nothing to install with npm)

### 1. Get the code
```
git clone https://github.com/Hobi0921/lostandfoundqcu.git
cd lostandfoundqcu
```
Or click **Code > Download ZIP** on GitHub and unzip it.

### 2. Start MySQL
Open the XAMPP Control Panel and click **Start** next to **MySQL**.

### 3. Make your config file
```
copy config.example.php config.php
```
Open `config.php` and change every `set-me` to any password you like. You will use these passwords to sign in. Ask the group leader if you want the same ones as everyone else.

### 4. Create the database
```
npm run db:reset
```

### 5. Run the app
```
npm start
```
Open **http://127.0.0.1:8000** in your browser. Keep the terminal window open while you use the app.

## Sign-in accounts

| Name | Email | Role |
|---|---|---|
| Ryan Laxamana | laxamana.25-9001@qcu.edu.ph | Student |
| Loa Candaza | candaza.25-9002@qcu.edu.ph | Student |
| Kasther Troi Segarra | k.segarra@qcu.edu.ph | Security Guard |
| Christien Jimenez | c.jimenez@qcu.edu.ph | Security Guard |
| Jellica Fontanilla | j.fontanilla@qcu.edu.ph | Security Guard |
| Reese Labuni | r.labuni@qcu.edu.ph | Administrator |

The passwords are the ones you typed in `config.php`.

## Things to try
- **Student:** search for an item and file a claim.
- **New student:** click **Create account** on the sign-in page. The account cannot sign in until the administrator (Reese Labuni) approves it in the **Sign-ups** tab.
- **Forgot password:** the administrator opens the **Passwords** tab, enters the person's email and gives them the temporary password. They must choose a new one when they sign in. Anyone signed in can also use **Change password** in the menu.
- **Disposal needs two guards:** sign in as Kasther Troi Segarra and approve, sign out, then sign in as Christien Jimenez and approve.

## If something goes wrong
- **Every page shows an error:** `config.php` is missing. Do step 3.
- **Database errors:** MySQL is not running. Do step 2.
- **Want fresh demo data:** run `npm run db:reset` again.
- **After downloading a newer version:** run `npm run db:migrate`. It keeps your accounts. XAMPP not at `C:\xampp`? Change the paths in `package.json`.
- **Page will not open:** use `127.0.0.1`, not `localhost`.

## Other commands
- `npm test` runs the automatic tests on a separate test database, so your demo data is safe.
- While `'testing' => true` in `config.php`, the sidebar shows **Testing tools**, including **Check permissions** and **Reset demo data**. Set it to `false` for a clean look.

## Presenting
See [docs/DEFENSE.md](docs/DEFENSE.md) for the defense steps, demo script and likely questions. To share the app over the internet during the defense, run this in a second terminal and share the address it prints:
```
cloudflared tunnel --url http://127.0.0.1:8000
```
If the built-in server is too slow (it handles one request at a time), serve the folder through XAMPP Apache instead. The steps are in `docs/DEFENSE.md`.
