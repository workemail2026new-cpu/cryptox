
<?php
require_once "config.php";

// Secure session check
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle logout before loading dashboard
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['logout'])) {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit("Invalid request");
    }

    $_SESSION = [];
    session_destroy();

    header("Location: login.php");
    exit;
}

// Get user details
$stmt = $pdo->prepare("
    SELECT id, name, email, balance, referral_code
    FROM users
    WHERE id = ?
");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    $_SESSION = [];
    session_destroy();

    header("Location: login.php");
    exit;
}

// Generate referral code if missing
if (empty($user['referral_code'])) {

    $newCode = 'CX' . $user_id . bin2hex(random_bytes(5));

    $stmt = $pdo->prepare("
        UPDATE users
        SET referral_code = ?
        WHERE id = ? AND referral_code IS NULL
    ");

    $stmt->execute([$newCode, $user_id]);

    $stmt = $pdo->prepare("
        SELECT referral_code
        FROM users
        WHERE id = ?
    ");
    $stmt->execute([$user_id]);

    $user['referral_code'] = $stmt->fetchColumn();
}

// Referral reward system
// 5 referrals = 10 USDT
// 10 referrals = 20 USDT
// 15 referrals = 30 USDT

try {

    $pdo->beginTransaction();

    // Lock the account to prevent concurrent reward processing
    $stmt = $pdo->prepare("
        SELECT id
        FROM users
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$user_id]);

    // Count referrals
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM users
        WHERE referred_by = ?
    ");
    $stmt->execute([$user_id]);

    $totalReferrals = (int) $stmt->fetchColumn();

    // Calculate completed 5-person milestones
    $earnedMilestone = (int) (floor($totalReferrals / 5) * 5);

    for ($milestone = 5; $milestone <= $earnedMilestone; $milestone += 5) {

        // Unique milestone prevents duplicate rewards
        $stmt = $pdo->prepare("
            INSERT IGNORE INTO referral_rewards
            (user_id, milestone, amount)
            VALUES (?, ?, 10.00)
        ");

        $stmt->execute([$user_id, $milestone]);

        // Credit wallet only if this milestone is new
        if ($stmt->rowCount() === 1) {

            $stmt = $pdo->prepare("
                UPDATE users
                SET balance = balance + 10.00
                WHERE id = ?
            ");

            $stmt->execute([$user_id]);

            $stmt = $pdo->prepare("
                INSERT INTO wallet_transactions
                (user_id, type, amount, description, created_at)
                VALUES (?, 'referral_bonus', 10.00, ?, NOW())
            ");

            $stmt->execute([
                $user_id,
                "Referral reward for $milestone successful referrals"
            ]);
        }
    }

    $pdo->commit();

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("Referral system error: " . $e->getMessage());

    die("Unable to load referral rewards. Please try again later.");
}

// Get total referrals
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM users
    WHERE referred_by = ?
");
$stmt->execute([$user_id]);

$totalReferrals = (int) $stmt->fetchColumn();

// Get total referral earnings
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM referral_rewards
    WHERE user_id = ?
");
$stmt->execute([$user_id]);

$referralEarnings = (float) $stmt->fetchColumn();

// Referral progress
$nextMilestone = ((int) floor($totalReferrals / 5) + 1) * 5;

$referralsRemaining = $nextMilestone - $totalReferrals;

$progress = ($totalReferrals % 5) * 20;

// Registration bonus
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM wallet_transactions
    WHERE user_id = ?
    AND type = 'registration_bonus'
");
$stmt->execute([$user_id]);

$bonus = (float) $stmt->fetchColumn();

// Refresh wallet balance
$stmt = $pdo->prepare("
    SELECT balance
    FROM users
    WHERE id = ?
");
$stmt->execute([$user_id]);

$user['balance'] = $stmt->fetchColumn();

// Referral link
// CHANGE THIS TO YOUR REAL WEBSITE DOMAIN
$websiteUrl = "https://yourwebsite.com";

$referralLink = $websiteUrl . "/register.php?ref="
              . urlencode($user['referral_code']);

// Recent transactions
$stmt = $pdo->prepare("
    SELECT type, amount, description, created_at
    FROM wallet_transactions
    WHERE user_id = ?
    ORDER BY id DESC
    LIMIT 10
");

$stmt->execute([$user_id]);

$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>CryptoX Dashboard</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #08111f;
            color: #fff;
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
            max-width: 1100px;
            margin: 35px auto;
        }

        .welcome {
            margin-bottom: 25px;
        }

        .cards {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
        }

        .card {
            background: #14243a;
            padding: 25px;
            border-radius: 14px;
            border: 1px solid #243b55;
        }

        .card h3 {
            color: #aabbd0;
            font-size: 15px;
            margin-top: 0;
        }

        .amount {
            font-size: 30px;
            font-weight: bold;
            color: #00e6a0;
        }

        .bonus {
            color: #ffd166;
        }

        .section {
            margin-top: 35px;
        }

        /* Referral section */

        .referral-card {
            background: linear-gradient(
                135deg,
                #14243a,
                #102d36
            );

            border: 1px solid #00a879;
            padding: 30px;
            border-radius: 15px;
        }

        .referral-card h2 {
            color: #00e6a0;
            margin-top: 0;
        }

        .referral-stats {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin: 25px 0;
        }

        .referral-stat {
            background: #081a2b;
            padding: 20px;
            border-radius: 10px;
        }

        .referral-stat p {
            color: #aabbd0;
            margin-bottom: 8px;
        }

        .referral-stat h2 {
            margin: 0;
            font-size: 28px;
        }

        .progress-container {
            background: #263950;
            height: 13px;
            border-radius: 20px;
            overflow: hidden;
            margin: 15px 0;
        }

        .progress-bar {
            background: #00e6a0;
            height: 100%;
            border-radius: 20px;
            transition: width .3s;
        }

        .referral-input {
            width: 100%;
            padding: 14px;
            background: #08111f;
            color: #00e6a0;
            border: 1px solid #34506b;
            border-radius: 7px;
            margin: 10px 0;
            font-size: 14px;
        }

        .btn {
            background: #00e6a0;
            color: #08111f;
            border: 0;
            padding: 12px 20px;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
        }

        .copy-btn {
            width: 100%;
            margin-top: 5px;
        }

        .logout {
            background: #ff5252;
            color: white;
        }

        /* Transactions */

        table {
            width: 100%;
            border-collapse: collapse;
            background: #14243a;
            border-radius: 12px;
            overflow: hidden;
        }

        th, td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #263950;
        }

        th {
            color: #00e6a0;
        }

        .empty {
            color: #aabbd0;
            padding: 20px;
        }

        .reward-note {
            color: #ffd166;
            font-weight: bold;
        }

        @media(max-width: 600px) {

            header {
                padding: 15px 5%;
            }

            .container {
                width: 92%;
            }

            .referral-card {
                padding: 20px;
            }

            table {
                font-size: 12px;
            }

            th, td {
                padding: 10px 6px;
            }

            .amount {
                font-size: 25px;
            }

        }

    </style>

</head>

<body>

<header>

    <div class="logo">CryptoX</div>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars(
                   $_SESSION['csrf_token'],
                   ENT_QUOTES,
                   'UTF-8'
               ) ?>">

        <button class="btn logout"
                type="submit"
                name="logout">

            Logout

        </button>

    </form>

</header>

<div class="container">

    <!-- Welcome -->

    <div class="welcome">

        <h2>
            Welcome,
            <?= htmlspecialchars(
                $user['name'],
                ENT_QUOTES,
                'UTF-8'
            ) ?>!
        </h2>

        <p>Your CryptoX account dashboard</p>

    </div>


    <!-- Wallet Cards -->

    <div class="cards">

        <div class="card">

            <h3>Total Wallet Balance</h3>

            <div class="amount">

                <?= number_format(
                    (float)$user['balance'],
                    2
                ) ?> USDT

            </div>


            <a href="withdrawal.php"
       style="
       display:inline-block;
       background:#00e6a0;
       color:#08111f;
       padding:12px 22px;
       border-radius:7px;
       text-decoration:none;
       font-weight:bold;
       margin-top:15px;">
       Withdraw USDT
    </a>



        </div>


        <div class="card">

            <h3>Registration Bonus</h3>

            <div class="amount bonus">

                <?= number_format($bonus, 2) ?> USDT

            </div>

            <p>Welcome bonus credited on registration</p>

        </div>


        <div class="card">

            <h3>Account Email</h3>

            <p>
                <?= htmlspecialchars(
                    $user['email'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </p>

        </div>

    </div>


    <!-- Referral System -->

    <div class="section">

        <div class="referral-card">

            <h2>Invite Friends & Earn 10 USDT!</h2>

            <p>
                Invite 5 friends to CryptoX and receive
                <strong style="color:#00e6a0;">
                    10 USDT
                </strong>
                directly in your wallet.
            </p>


            <div class="referral-stats">

                <div class="referral-stat">

                    <p>Total Referrals</p>

                    <h2>
                        <?= $totalReferrals ?>
                    </h2>

                </div>


                <div class="referral-stat">

                    <p>Referral Earnings</p>

                    <h2>
                        <?= number_format(
                            $referralEarnings,
                            2
                        ) ?> USDT
                    </h2>

                </div>


                <div class="referral-stat">

                    <p>Next Reward</p>

                    <h2>10 USDT</h2>

                </div>

            </div>


            <h3>Referral Progress</h3>

            <div class="progress-container">

                <div class="progress-bar"
                     style="width:<?= $progress ?>%;">
                </div>

            </div>

            <p>
                <?= $totalReferrals % 5 ?> of 5 referrals completed
            </p>

            <p class="reward-note">

                Refer <?= $referralsRemaining ?>
                more people to unlock your next 10 USDT!

            </p>


            <h3>Your Referral Link</h3>

            <input
                type="text"
                class="referral-input"
                id="referralLink"
                value="<?= htmlspecialchars(
                    $referralLink,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
                readonly
            >

            <button class="btn copy-btn"
                    type="button"
                    onclick="copyReferralLink()">

                Copy Referral Link

            </button>

        </div>

    </div>


    <!-- Recent Transactions -->

    <div class="section">

        <h2>Recent Transactions</h2>

        <?php if (count($transactions) > 0): ?>

            <table>

                <thead>

                    <tr>

                        <th>Type</th>

                        <th>Amount</th>

                        <th>Description</th>

                        <th>Date</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($transactions as $transaction): ?>

                    <tr>

                        <td>
                            <?= htmlspecialchars(
                                $transaction['type'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </td>

                        <td>
                            <?= number_format(
                                (float)$transaction['amount'],
                                2
                            ) ?> USDT
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $transaction['description'] ?? '',
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $transaction['created_at'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        <?php else: ?>

            <div class="card empty">

                No transactions yet.

            </div>

        <?php endif; ?>

    </div>

</div>


<script>

function copyReferralLink() {

    const link = document.getElementById("referralLink");

    if (navigator.clipboard && window.isSecureContext) {

        navigator.clipboard.writeText(link.value)
            .then(() => {
                alert("Referral link copied successfully!");
            })
            .catch(() => {
                fallbackCopy(link);
            });

    } else {

        fallbackCopy(link);

    }

}

function fallbackCopy(link) {

    link.select();
    link.setSelectionRange(0, 99999);

    const copied = document.execCommand("copy");

    alert(
        copied
            ? "Referral link copied successfully!"
            : "Unable to copy. Please copy the link manually."
    );

}

</script>

</body>
</html>
