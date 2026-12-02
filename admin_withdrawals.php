
<?php
require_once "config.php";

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Admin login check
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$admin_id = (int) $_SESSION['user_id'];

// Verify admin permission from database
$stmt = $pdo->prepare("
    SELECT id, name, email, is_admin
    FROM users
    WHERE id = ?
");
$stmt->execute([$admin_id]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin || (int)$admin['is_admin'] !== 1) {
    http_response_code(403);
    exit("Access denied. Admin permission required.");
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$messageType = "";

// Process admin actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit("Invalid security token.");
    }

    $withdrawal_id = filter_input(
        INPUT_POST,
        'withdrawal_id',
        FILTER_VALIDATE_INT
    );

    $action = $_POST['action'] ?? '';
    $transactionHash = trim($_POST['transaction_hash'] ?? '');

    if (!$withdrawal_id || $withdrawal_id < 1) {
        $message = "Invalid withdrawal ID.";
        $messageType = "error";

    } else {

        try {

            $pdo->beginTransaction();

            // Lock withdrawal record
            $stmt = $pdo->prepare("
                SELECT id, user_id, amount, status
                FROM withdrawals
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->execute([$withdrawal_id]);
            $withdrawal = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$withdrawal) {
                throw new Exception("Withdrawal request not found.");
            }

            if ($action === 'approve') {

                if ($withdrawal['status'] !== 'pending') {
                    throw new Exception(
                        "Only pending requests can be approved."
                    );
                }

                $stmt = $pdo->prepare("
                    UPDATE withdrawals
                    SET status = 'approved',
                        updated_at = NOW()
                    WHERE id = ?
                ");

                $stmt->execute([$withdrawal_id]);

                $message = "Withdrawal approved successfully.";

            } elseif ($action === 'reject') {

                if ($withdrawal['status'] !== 'pending') {
                    throw new Exception(
                        "Only pending requests can be rejected."
                    );
                }

                $stmt = $pdo->prepare("
                    UPDATE withdrawals
                    SET status = 'rejected',
                        updated_at = NOW()
                    WHERE id = ?
                ");

                $stmt->execute([$withdrawal_id]);

                $message = "Withdrawal rejected successfully.";

            } elseif ($action === 'paid') {

                if ($withdrawal['status'] !== 'approved') {
                    throw new Exception(
                        "Only approved withdrawals can be marked paid."
                    );
                }

                // TRON transaction IDs are 64 hexadecimal characters
                if (!preg_match('/^[a-fA-F0-9]{64}$/', $transactionHash)) {
                    throw new Exception(
                        "Enter a valid 64-character blockchain transaction hash."
                    );
                }

                // Save payment transaction hash
                $stmt = $pdo->prepare("
                    UPDATE withdrawals
                    SET status = 'paid',
                        transaction_hash = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");

                $stmt->execute([
                    $transactionHash,
                    $withdrawal_id
                ]);

                $message = "Withdrawal marked as paid successfully.";

            } else {

                throw new Exception("Invalid admin action.");

            }

            $pdo->commit();
            $messageType = "success";

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $message = $e->getMessage();
            $messageType = "error";

            error_log("Admin withdrawal error: " . $e->getMessage());
        }
    }
}

// Get withdrawal statistics
$stmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(CASE WHEN status = 'pending'
            THEN 1 ELSE 0 END), 0) AS pending,
        COALESCE(SUM(CASE WHEN status = 'approved'
            THEN 1 ELSE 0 END), 0) AS approved,
        COALESCE(SUM(CASE WHEN status = 'rejected'
            THEN 1 ELSE 0 END), 0) AS rejected,
        COALESCE(SUM(CASE WHEN status = 'paid'
            THEN 1 ELSE 0 END), 0) AS paid
    FROM withdrawals
");

$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Get all withdrawal requests
$stmt = $pdo->query("
    SELECT
        w.id,
        w.user_id,
        w.amount,
        w.wallet_address,
        w.network,
        w.status,
        w.transaction_hash,
        w.created_at,
        w.updated_at,
        u.name,
        u.email
    FROM withdrawals w
    INNER JOIN users u ON u.id = w.user_id
    ORDER BY
        CASE w.status
            WHEN 'pending' THEN 1
            WHEN 'approved' THEN 2
            WHEN 'rejected' THEN 3
            WHEN 'paid' THEN 4
        END,
        w.id DESC
    LIMIT 200
");

$withdrawals = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>CryptoX Admin Withdrawals</title>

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
    padding: 20px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.logo {
    font-size: 25px;
    font-weight: bold;
    color: #00e6a0;
}

.container {
    width: 94%;
    max-width: 1400px;
    margin: 35px auto;
}

h2 {
    color: #00e6a0;
}

.admin-info {
    color: #aabbd0;
}

.stats {
    display: grid;
    grid-template-columns:
        repeat(auto-fit, minmax(170px, 1fr));
    gap: 18px;
    margin: 25px 0;
}

.card {
    background: #14243a;
    border: 1px solid #243b55;
    border-radius: 12px;
    padding: 22px;
}

.card p {
    color: #aabbd0;
    margin: 0 0 12px;
}

.number {
    font-size: 30px;
    font-weight: bold;
    color: #00e6a0;
}

.pending {
    color: #ffd166;
}

.approved {
    color: #00e6a0;
}

.rejected {
    color: #ff5252;
}

.paid {
    color: #65b7ff;
}

.message {
    padding: 15px;
    border-radius: 8px;
    margin: 20px 0;
}

.success {
    background: #123d30;
    color: #00e6a0;
}

.error {
    background: #481e27;
    color: #ff7777;
}

.table-wrapper {
    overflow-x: auto;
    border-radius: 12px;
}

table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
    background: #14243a;
}

th, td {
    padding: 14px;
    text-align: left;
    border-bottom: 1px solid #263950;
    vertical-align: top;
}

th {
    color: #00e6a0;
    background: #101d30;
}

td {
    font-size: 13px;
}

.wallet {
    max-width: 180px;
    word-break: break-all;
    color: #aabbd0;
}

.hash {
    max-width: 180px;
    word-break: break-all;
    color: #65b7ff;
}

.status {
    font-weight: bold;
    text-transform: uppercase;
}

.btn {
    padding: 9px 13px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
    margin: 3px 0;
}

.btn-approve {
    background: #00e6a0;
    color: #08111f;
}

.btn-reject {
    background: #ff5252;
    color: white;
}

.btn-paid {
    background: #65b7ff;
    color: #08111f;
}

.btn:disabled {
    opacity: .5;
    cursor: not-allowed;
}

.hash-input {
    width: 180px;
    padding: 9px;
    margin: 5px 0;
    background: #08111f;
    border: 1px solid #34506b;
    border-radius: 6px;
    color: white;
}

.logout {
    color: #ff7777;
    text-decoration: none;
}

.no-data {
    padding: 25px;
    background: #14243a;
    border-radius: 10px;
    color: #aabbd0;
}

@media(max-width:600px) {

    .container {
        width: 96%;
    }

    header {
        padding: 16px 4%;
    }

    .number {
        font-size: 25px;
    }

}

</style>

</head>

<body>

<header>

    <div class="logo">CryptoX Admin</div>

    <a href="dashboard.php" class="logout">
        Back to Dashboard
    </a>

</header>

<div class="container">

    <h2>Withdrawal Management</h2>

    <p class="admin-info">
        Welcome,
        <?= htmlspecialchars($admin['name'], ENT_QUOTES, 'UTF-8') ?>
        | Manage user withdrawal requests.
    </p>

    <?php if ($message): ?>

        <div class="message <?= $messageType ?>">
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </div>

    <?php endif; ?>


    <!-- Statistics -->

    <div class="stats">

        <div class="card">
            <p>Total Requests</p>
            <div class="number">
                <?= (int)$stats['total'] ?>
            </div>
        </div>

        <div class="card">
            <p>Pending Requests</p>
            <div class="number pending">
                <?= (int)$stats['pending'] ?>
            </div>
        </div>

        <div class="card">
            <p>Approved Requests</p>
            <div class="number approved">
                <?= (int)$stats['approved'] ?>
            </div>
        </div>

        <div class="card">
            <p>Rejected Requests</p>
            <div class="number rejected">
                <?= (int)$stats['rejected'] ?>
            </div>
        </div>

        <div class="card">
            <p>Paid Requests</p>
            <div class="number paid">
                <?= (int)$stats['paid'] ?>
            </div>
        </div>

    </div>


    <!-- Withdrawal Table -->

    <h2>All Withdrawal Requests</h2>

    <?php if (count($withdrawals) > 0): ?>

    <div class="table-wrapper">

        <table>

            <thead>

                <tr>
                    <th>ID</th>
                    <th>User</th>
                    <th>Amount</th>
                    <th>Wallet Address</th>
                    <th>Network</th>
                    <th>Status</th>
                    <th>Transaction Hash</th>
                    <th>Date</th>
                    <th>Admin Action</th>
                </tr>

            </thead>

            <tbody>

            <?php foreach ($withdrawals as $w): ?>

                <tr>

                    <td>
                        #<?= (int)$w['id'] ?>
                    </td>

                    <td>
                        <strong>
                            <?= htmlspecialchars($w['name'], ENT_QUOTES, 'UTF-8') ?>
                        </strong>

                        <br>

                        <?= htmlspecialchars($w['email'], ENT_QUOTES, 'UTF-8') ?>

                        <br>

                        User ID: <?= (int)$w['user_id'] ?>
                    </td>

                    <td>
                        <strong>
                            <?= number_format((float)$w['amount'], 2) ?>
                            USDT
                        </strong>
                    </td>

                    <td class="wallet">
                        <?= htmlspecialchars($w['wallet_address'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($w['network'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <td class="status <?= htmlspecialchars($w['status'], ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($w['status'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <td class="hash">
                        <?= htmlspecialchars($w['transaction_hash'] ?? 'Not paid', ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($w['created_at'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <td>

                        <?php if ($w['status'] === 'pending'): ?>

                            <form method="POST"
                                  onsubmit="return confirm('Approve this withdrawal request?');">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                                <input type="hidden"
                                       name="withdrawal_id"
                                       value="<?= (int)$w['id'] ?>">

                                <button class="btn btn-approve"
                                        name="action"
                                        value="approve">
                                    Approve
                                </button>

                            </form>


                            <form method="POST"
                                  onsubmit="return confirm('Reject this withdrawal request?');">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                                <input type="hidden"
                                       name="withdrawal_id"
                                       value="<?= (int)$w['id'] ?>">

                                <button class="btn btn-reject"
                                        name="action"
                                        value="reject">
                                    Reject
                                </button>

                            </form>

                        <?php elseif ($w['status'] === 'approved'): ?>

                            <form method="POST"
                                  onsubmit="return confirm('Confirm that you have sent the USDT before marking this request paid?');">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                                <input type="hidden"
                                       name="withdrawal_id"
                                       value="<?= (int)$w['id'] ?>">

                                <input
                                    type="text"
                                    name="transaction_hash"
                                    class="hash-input"
                                    placeholder="64-character TX hash"
                                    maxlength="64"
                                    pattern="[a-fA-F0-9]{64}"
                                    required
                                >

                                <button class="btn btn-paid"
                                        name="action"
                                        value="paid">
                                    Mark Paid
                                </button>

                            </form>

                        <?php else: ?>

                            <span style="color:#aabbd0;">
                                No action available
                            </span>

                        <?php endif; ?>

                    </td>

                </tr>

            <?php endforeach; ?>

            </tbody>

        </table>

    </div>

    <?php else: ?>

        <div class="no-data">
            No withdrawal requests found.
        </div>

    <?php endif; ?>

</div>

</body>
</html>
