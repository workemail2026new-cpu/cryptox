
<?php
require_once "config.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare(
    "SELECT name, balance, deposit_address
     FROM users WHERE id = ?"
);
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    die("Account not found.");
}

$error = "";
$success = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )) {
        $error = "Invalid request.";
    } else {

        $amount = trim($_POST['amount'] ?? '');
        $tx_hash = strtolower(trim($_POST['tx_hash'] ?? ''));

        if (!$user['deposit_address']) {
            $error = "Deposit address is not assigned yet.";
        } elseif (
            !preg_match('/^\d+(\.\d{1,8})?$/', $amount) ||
            (float)$amount <= 0
        ) {
            $error = "Enter a valid deposit amount.";
        } elseif (!preg_match('/^[a-f0-9]{64}$/', $tx_hash)) {
            $error = "Enter a valid TRON transaction hash.";
        } else {

            try {
                $insert = $pdo->prepare(
                    "INSERT INTO deposits
                    (user_id, network, coin, amount,
                     wallet_address, tx_hash, status)
                    VALUES (?, 'TRC20', 'USDT', ?, ?, ?, 'pending')"
                );

                $insert->execute([
                    $user_id,
                    $amount,
                    $user['deposit_address'],
                    $tx_hash
                ]);

                $success = "Deposit submitted! Waiting for blockchain verification.";

            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $error = "This transaction has already been submitted.";
                } else {
                    $error = "Unable to submit deposit. Try again.";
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
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Deposit USDT - CryptoX</title>

<style>
* {
    box-sizing: border-box;
}

body {
    background: #08111f;
    color: white;
    font-family: Arial, sans-serif;
    padding: 20px;
}

.container {
    max-width: 500px;
    margin: 40px auto;
    background: #13243a;
    padding: 30px;
    border-radius: 15px;
    border: 1px solid #263e56;
}

h2 {
    text-align: center;
    color: #20d6a0;
    margin-bottom: 20px;
}

.network {
    background: #124b3b;
    padding: 15px;
    border-radius: 8px;
    text-align: center;
    margin-bottom: 20px;
}

label {
    display: block;
    margin: 18px 0 8px;
}

input {
    width: 100%;
    padding: 13px;
    background: #081827;
    color: white;
    border: 1px solid #334b63;
    border-radius: 7px;
}

.address {
    background: #081827;
    border: 1px solid #20d6a0;
    padding: 15px;
    border-radius: 8px;
    word-break: break-all;
    line-height: 1.6;
}

button {
    background: #20d6a0;
    color: #071b19;
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 7px;
    font-weight: bold;
    margin-top: 20px;
    cursor: pointer;
}

.message {
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 15px;
}

.error {
    background: #5b202b;
    color: #ffb6c0;
}

.success {
    background: #124b3b;
    color: #8cf5cd;
}

.note {
    color: #9eb0c5;
    font-size: 13px;
    line-height: 1.6;
    margin-top: 18px;
}

a {
    color: #20d6a0;
    text-decoration: none;
}
</style>
</head>

<body>

<div class="container">

<h2>Deposit USDT</h2>

<div class="network">
    <strong>USDT - TRC20 Network</strong>
    <p>TRON Network</p>
</div>

<?php if ($error): ?>
    <div class="message error">
        <?= htmlspecialchars($error) ?>
    </div>
<?php endif; ?>

<?php if ($success): ?>
    <div class="message success">
        <?= htmlspecialchars($success) ?>
    </div>
<?php endif; ?>

<label>Your Deposit Address</label>

<?php if ($user['deposit_address']): ?>

    <div class="address" id="depositAddress">
        <?= htmlspecialchars($user['deposit_address']) ?>
    </div>

    <button type="button" onclick="copyAddress()">
        COPY DEPOSIT ADDRESS
    </button>

    <form method="POST">

        <input type="hidden" name="csrf_token"
        value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <label>Deposit Amount (USDT)</label>
        <input type="number" name="amount"
        step="0.00000001" min="0.00000001"
        placeholder="Enter amount" required>

        <label>TRON Transaction Hash</label>
        <input type="text" name="tx_hash"
        maxlength="64" minlength="64"
        placeholder="Enter transaction hash" required>

        <button type="submit">
            SUBMIT DEPOSIT
        </button>

    </form>

<?php else: ?>

    <div class="message error">
        Your unique deposit address has not been assigned.
        Please contact support.
    </div>

<?php endif; ?>

<div class="note">
    ⚠️ Send only genuine USDT using the TRC20 network.
    Always check the deposit address before transferring.
    Deposits remain pending until independently verified.
</div>

<p style="text-align:center;margin-top:25px">
    <a href="dashboard.php">← Back to Dashboard</a>
</p>

</div>

<script>
function copyAddress() {
    const address = document.getElementById('depositAddress').innerText.trim();

    navigator.clipboard.writeText(address).then(() => {
        alert("Deposit address copied!");
    }).catch(() => {
        alert("Please copy the address manually.");
    });
}
</script>

</body>
</html>
