
<?php
require_once "config.php";

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];

// CSRF protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$messageType = "";

// Get user
$stmt = $pdo->prepare("
    SELECT id, name, email
    FROM users
    WHERE id = ?
");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header("Location: login.php");
    exit;
}

// Process withdrawal request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit("Invalid request");
    }

    $walletAddress = trim($_POST['wallet_address'] ?? '');

    try {

        if (!preg_match('/^T[a-zA-Z0-9]{33}$/', $walletAddress)) {
            throw new Exception("Enter a valid TRC20 wallet address.");
        }

        $pdo->beginTransaction();

        // Lock user account
        $stmt = $pdo->prepare("
            SELECT id FROM users
            WHERE id = ?
            FOR UPDATE
        ");
        $stmt->execute([$user_id]);

        // Count successful referrals
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM users
            WHERE referred_by = ?
        ");
        $stmt->execute([$user_id]);

        $referrals = (int)$stmt->fetchColumn();

        // Calculate referral earnings
        $earnedMilestones = (int)(floor($referrals / 5) * 5);

        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount), 0)
            FROM referral_rewards
            WHERE user_id = ?
            AND milestone <= ?
        ");
        $stmt->execute([$user_id, $earnedMilestones]);

        $totalEarned = (float)$stmt->fetchColumn();

        // Count pending and paid/approved withdrawals
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount), 0)
            FROM withdrawals
            WHERE user_id = ?
            AND status IN ('pending', 'approved', 'paid')
        ");
        $stmt->execute([$user_id]);

        $alreadyRequested = (float)$stmt->fetchColumn();

        $available = max(0, $totalEarned - $alreadyRequested);

        if ($available < 10) {
            throw new Exception(
                "You need at least 5 successful referrals and 10 USDT available to withdraw."
            );
        }

        // Withdraw one 10 USDT reward at a time
        $amount = 10.00;

        $stmt = $pdo->prepare("
            INSERT INTO withdrawals
            (user_id, amount, wallet_address, network, status)
            VALUES (?, ?, ?, 'TRC20', 'pending')
        ");

        $stmt->execute([
            $user_id,
            $amount,
            $walletAddress
        ]);

        $pdo->commit();

        $message = "Your 10 USDT withdrawal request was submitted successfully. Awaiting admin approval.";
        $messageType = "success";

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $message = $e->getMessage();
        $messageType = "error";
    }
}

// Refresh referral information
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM users
    WHERE referred_by = ?
");
$stmt->execute([$user_id]);

$totalReferrals = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM referral_rewards
    WHERE user_id = ?
    AND milestone <= ?
");
$stmt->execute([
    $user_id,
    (int)(floor($totalReferrals / 5) * 5)
]);

$totalEarned = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM withdrawals
    WHERE user_id = ?
    AND status IN ('pending', 'approved', 'paid')
");
$stmt->execute([$user_id]);

$alreadyRequested = (float)$stmt->fetchColumn();

$available = max(0, $totalEarned - $alreadyRequested);

$progress = ($totalReferrals % 5) * 20;

// Withdrawal history
$stmt = $pdo->prepare("
    SELECT amount, wallet_address, network, status, created_at
    FROM withdrawals
    WHERE user_id = ?
    ORDER BY id DESC
    LIMIT 20
");
$stmt->execute([$user_id]);

$withdrawals = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>CryptoX Withdrawals</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #08111f;
    color: white;
    font-family: Arial, sans-serif;
}

header {
    background: #101d30;
    padding: 20px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.logo {
    color: #00e6a0;
    font-size: 25px;
    font-weight: bold;
}

.container {
    width: 90%;
    max-width: 1000px;
    margin: 35px auto;
}

.card {
    background: #14243a;
    border: 1px solid #243b55;
    border-radius: 14px;
    padding: 25px;
    margin-bottom: 22px;
}

h2 {
    color: #00e6a0;
}

.amount {
    color: #00e6a0;
    font-size: 32px;
    font-weight: bold;
}

.label {
    color: #aabbd0;
    margin-bottom: 8px;
}

input {
    width: 100%;
    padding: 14px;
    background: #08111f;
    border: 1px solid #34506b;
    border-radius: 7px;
    color: white;
    margin: 10px 0 18px;
}

button {
    background: #00e6a0;
    color: #08111f;
    border: 0;
    padding: 14px 22px;
    border-radius: 7px;
    font-weight: bold;
    cursor: pointer;
}

button:disabled {
    opacity: .5;
    cursor: not-allowed;
}

.back {
    color: #00e6a0;
    text-decoration: none;
}

.progress {
    background: #263950;
    height: 12px;
    border-radius: 20px;
    overflow: hidden;
    margin: 15px 0;
}

.progress div {
    background: #00e6a0;
    height: 100%;
}

.success {
    background: #123d30;
    padding: 15px;
    border-radius: 8px;
    color: #00e6a0;
    margin-bottom: 20px;
}

.error {
    background: #481e27;
    padding: 15px;
    border-radius: 8px;
    color: #ff7777;
    margin-bottom: 20px;
}

table {
    width: 100%;
    border-collapse: collapse;
    background: #14243a;
}

th, td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid #263950;
}

th {
    color: #00e6a0;
}

.status {
    color: #ffd166;
    font-weight: bold;
}

@media(max-width:600px) {
    .container {
        width: 94%;
    }

    table {
        font-size: 11px;
    }

    th, td {
        padding: 8px 5px;
    }
}

</style>

</head>

<body>

<header>

    <div class="logo">CryptoX</div>

    <a href="dashboard.php" class="back">
        Dashboard
    </a>

</header>

<div class="container">

    <h2>Withdraw USDT</h2>

    <p>Withdraw your referral rewards through TRC20.</p>

    <?php if ($message): ?>

        <div class="<?= $messageType === 'success' ? 'success' : 'error' ?>">
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </div>

    <?php endif; ?>


    <div class="card">

        <p class="label">Available Withdrawal Balance</p>

        <div class="amount">
            <?= number_format($available, 2) ?> USDT
        </div>

        <p class="label">
            Minimum withdrawal: 10 USDT
        </p>

    </div>


    <div class="card">

        <h2>Referral Requirements</h2>

        <p>Total Successful Referrals:
            <strong><?= $totalReferrals ?></strong>
        </p>

        <div class="progress">
            <div style="width:<?= $progress ?>%"></div>
        </div>

        <p>
            <?= $totalReferrals % 5 ?> / 5 referrals completed
        </p>

        <p>
            Every 5 referrals = <strong style="color:#00e6a0">10 USDT</strong>
        </p>

    </div>


    <div class="card">

        <h2>Withdrawal Request</h2>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <label class="label">
                TRC20 USDT Wallet Address
            </label>

            <input
                type="text"
                name="wallet_address"
                placeholder="Enter your TRON wallet address"
                required
                maxlength="100"
            >

            <label class="label">
                Withdrawal Amount
            </label>

            <input
                type="text"
                value="10 USDT"
                readonly
            >

            <button
                type="submit"
                <?= $available < 10 ? 'disabled' : '' ?>
            >
                Request 10 USDT Withdrawal
            </button>

        </form>

        <p style="color:#aabbd0;font-size:13px;margin-top:15px;">
            Withdrawal requests are subject to admin verification and approval.
        </p>

    </div>


    <div class="card">

        <h2>Withdrawal History</h2>

        <?php if (count($withdrawals) > 0): ?>

            <table>

                <thead>
                    <tr>
                        <th>Amount</th>
                        <th>Network</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($withdrawals as $w): ?>

                    <tr>

                        <td>
                            <?= number_format((float)$w['amount'], 2) ?> USDT
                        </td>

                        <td>
                            <?= htmlspecialchars($w['network'], ENT_QUOTES, 'UTF-8') ?>
                        </td>

                        <td class="status">
                            <?= htmlspecialchars($w['status'], ENT_QUOTES, 'UTF-8') ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($w['created_at'], ENT_QUOTES, 'UTF-8') ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        <?php else: ?>

            <p>No withdrawal requests yet.</p>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
