
<?php
require_once "config.php";

// Redirect logged-in users
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF validation
    if (!hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )) {
        $error = "Invalid request. Please refresh the page.";

    } else {

        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        // Validation
        if ($name === "" || strlen($name) > 100) {
            $error = "Please enter a valid name.";

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";

        } elseif (strlen($password) < 8) {
            $error = "Password must contain at least 8 characters.";

        } elseif ($password !== $confirm_password) {
            $error = "Passwords do not match.";

        } else {

            try {

                // Start database transaction
                $pdo->beginTransaction();

                // Check duplicate email
                $check = $pdo->prepare(
                    "SELECT id FROM users WHERE email = ?"
                );

                $check->execute([$email]);

                if ($check->fetch()) {
                    throw new Exception("Email already registered.");
                }

                // Hash password
                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Create new user with zero initial balance
                $insertUser = $pdo->prepare(
                    "INSERT INTO users
                    (name, email, password, balance)
                    VALUES (?, ?, ?, 0.00000000)"
                );

                $insertUser->execute([
                    $name,
                    $email,
                    $hashedPassword
                ]);

                // Get new user ID
                $userId = (int)$pdo->lastInsertId();

                // Registration bonus: 10 USDT
                $bonusAmount = '10.00000000';

                // Record bonus transaction
                $bonusTransaction = $pdo->prepare(
                    "INSERT INTO wallet_transactions
                    (user_id, type, amount, description)
                    VALUES (?, ?, ?, ?)"
                );

                $bonusTransaction->execute([
                    $userId,
                    'registration_bonus',
                    $bonusAmount,
                    '10 USDT Welcome Registration Bonus'
                ]);

                // Credit 10 USDT to wallet
                $updateBalance = $pdo->prepare(
                    "UPDATE users
                     SET balance = balance + ?
                     WHERE id = ?"
                );

                $updateBalance->execute([
                    $bonusAmount,
                    $userId
                ]);

                // Commit all changes together
                $pdo->commit();

                $success = "Congratulations! Your account has been created and 10 USDT has been credited to your wallet.";

            } catch (Throwable $e) {

                // Rollback if anything fails
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                if (
                    $e instanceof PDOException &&
                    $e->getCode() === '23000'
                ) {
                    $error = "This email is already registered.";

                } elseif ($e instanceof PDOException) {
                    $error = "Registration failed. Please try again.";

                } else {
                    $error = $e->getMessage();
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<title>Register - CryptoX</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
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
    max-width: 440px;

    background: #13243a;

    padding: 35px;

    border-radius: 16px;

    border: 1px solid #263e56;

    box-shadow: 0 15px 45px rgba(0,0,0,.35);
}

.logo {
    text-align: center;

    font-size: 30px;

    font-weight: bold;

    color: #20d6a0;

    margin-bottom: 25px;
}

.bonus-box {
    background: linear-gradient(
        135deg,
        #087c66,
        #123c54
    );

    border: 1px solid #20d6a0;

    padding: 20px;

    border-radius: 12px;

    text-align: center;

    margin-bottom: 25px;
}

.bonus-box .gift {
    font-size: 38px;
    margin-bottom: 10px;
}

.bonus-box h2 {
    color: #ffffff;
    margin-bottom: 8px;
}

.bonus-box h3 {
    color: #75ffd1;
    font-size: 26px;
}

.bonus-box p {
    font-size: 13px;
    color: #d5eee8;
    margin-top: 8px;
}

.heading {
    text-align: center;
    font-size: 23px;
    margin-bottom: 10px;
}

.subtitle {
    color: #9aacc0;
    text-align: center;
    font-size: 14px;
    margin-bottom: 25px;
}

label {
    display: block;
    margin-bottom: 8px;
    margin-top: 17px;
    font-size: 14px;
}

input {
    width: 100%;

    padding: 14px;

    border-radius: 8px;

    border: 1px solid #334b63;

    background: #081827;

    color: white;

    font-size: 15px;

    outline: none;
}

input:focus {
    border-color: #20d6a0;
}

button {
    width: 100%;

    padding: 15px;

    background: #20d6a0;

    color: #071b19;

    border: none;

    border-radius: 8px;

    margin-top: 25px;

    font-size: 16px;

    font-weight: bold;

    cursor: pointer;
}

button:hover {
    background: #18bd8d;
}

.message {
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 18px;
    text-align: center;
    font-size: 14px;
    line-height: 1.5;
}

.error {
    background: #5b202b;
    color: #ffb6c0;
}

.success {
    background: #124b3b;
    color: #8cf5cd;
}

.success a {
    display: inline-block;
    margin-top: 12px;
    color: #ffffff;
    font-weight: bold;
}

.link {
    text-align: center;
    margin-top: 22px;
    color: #aab7c9;
    font-size: 14px;
}

a {
    color: #20d6a0;
    text-decoration: none;
}

.footer {
    text-align: center;
    margin-top: 25px;
    font-size: 12px;
    color: #718399;
}

</style>

</head>

<body>

<div class="container">

    <div class="logo">
        CRYPTOX
    </div>

    <!-- Registration Bonus -->

    <div class="bonus-box">

        <div class="gift">🎁</div>

        <h2>Welcome Bonus</h2>

        <h3>10 USDT FREE</h3>

        <p>
            Register today and receive 10 USDT
            in your CryptoX wallet!
        </p>

    </div>

    <h2 class="heading">
        Create Your Account
    </h2>

    <p class="subtitle">
        Join CryptoX cryptocurrency platform
    </p>

    <!-- Error Message -->

    <?php if ($error): ?>

        <div class="message error">

            <?= htmlspecialchars($error) ?>

        </div>

    <?php endif; ?>

    <!-- Success Message -->

    <?php if ($success): ?>

        <div class="message success">

            🎉 <?= htmlspecialchars($success) ?>

            <br>

            <a href="login.php">
                LOGIN TO YOUR ACCOUNT
            </a>

        </div>

    <?php endif; ?>

    <!-- Registration Form -->

    <form method="POST" action="">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
        >

        <label>Full Name</label>

        <input
            type="text"
            name="name"
            placeholder="Enter your full name"
            maxlength="100"
            required
        >

        <label>Email Address</label>

        <input
            type="email"
            name="email"
            placeholder="Enter your email address"
            maxlength="150"
            required
        >

        <label>Password</label>

        <input
            type="password"
            name="password"
            placeholder="Minimum 8 characters"
            minlength="8"
            required
        >

        <label>Confirm Password</label>

        <input
            type="password"
            name="confirm_password"
            placeholder="Confirm your password"
            minlength="8"
            required
        >

        <button type="submit">
            REGISTER & GET 10 USDT
        </button>

    </form>

    <div class="link">

        Already have an account?

        <a href="login.php">
            Login Now
        </a>

    </div>

    <div class="link">

        <a href="index.php">
            ← Back to Homepage
        </a>

    </div>

    <div class="footer">
        © <?= date("Y") ?> CryptoX. All Rights Reserved.
    </div>

</div>

</body>
</html>
