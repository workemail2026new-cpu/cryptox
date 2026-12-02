
<?php
require_once "config.php";

if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $error = "Invalid request. Please refresh the page.";
    } else {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $pass = $_POST['password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Invalid email or password.";
        } else {
            $stmt = $pdo->prepare(
                "SELECT id, name, email, password
                 FROM users WHERE email = ? LIMIT 1"
            );

            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($pass, $user['password'])) {

                session_regenerate_id(true);

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_email'] = $user['email'];

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header("Location: index.php");
                exit;

            } else {
                $error = "Invalid email or password.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login - CryptoX</title>

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    background: #08111f;
    color: white;
    font-family: Arial, sans-serif;
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 20px;
}

.container {
    width: 100%;
    max-width: 420px;
    background: #13243a;
    padding: 35px;
    border-radius: 15px;
    border: 1px solid #243d57;
}

.logo {
    color: #20d6a0;
    font-size: 28px;
    font-weight: bold;
    text-align: center;
    margin-bottom: 25px;
}

h2 {
    text-align: center;
    margin-bottom: 10px;
}

.subtitle {
    color: #9aacc0;
    text-align: center;
    margin-bottom: 25px;
}

label {
    display: block;
    margin: 17px 0 8px;
}

input {
    width: 100%;
    padding: 14px;
    background: #081827;
    border: 1px solid #334b63;
    border-radius: 7px;
    color: white;
    outline: none;
}

input:focus {
    border-color: #20d6a0;
}

button {
    width: 100%;
    padding: 15px;
    margin-top: 25px;
    background: #20d6a0;
    border: none;
    border-radius: 7px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
}

.error {
    background: #5b202b;
    color: #ffb6c0;
    padding: 12px;
    border-radius: 7px;
    text-align: center;
    margin-bottom: 15px;
}

.link {
    text-align: center;
    margin-top: 22px;
    color: #aab7c9;
}

a {
    color: #20d6a0;
    text-decoration: none;
}
</style>
</head>

<body>

<div class="container">

    <div class="logo">CRYPTOX</div>

    <h2>Welcome Back!</h2>
    <p class="subtitle">Login to your CryptoX account</p>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">

        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <label>Email Address</label>
        <input type="email" name="email"
               placeholder="Enter your email" required>

        <label>Password</label>
        <input type="password" name="password"
               placeholder="Enter your password" required>

        <button type="submit">LOGIN NOW</button>

    </form>

    <div class="link">
        Don't have an account?
        <a href="register.php">Register Now</a>
    </div>

    <div class="link">
        <a href="index.php">← Back to Home</a>
    </div>

</div>

</body>
</html>
