
<?php
// Crypto Platform Homepage
$register_url = "register.php";
$login_url = "login.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Crypto Platform - Welcome Bonus</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #08111f;
    color: white;
}

header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 22px 8%;
    background: #101d30;
}

.logo {
    font-size: 25px;
    font-weight: bold;
    color: #22d3a6;
}

nav a {
    color: white;
    text-decoration: none;
    margin-left: 20px;
}

.btn {
    display: inline-block;
    background: #18c995;
    color: #071b19;
    padding: 13px 25px;
    border-radius: 7px;
    text-decoration: none;
    font-weight: bold;
}

.hero {
    text-align: center;
    padding: 110px 20px;
}

.hero h1 {
    font-size: 45px;
    margin-bottom: 20px;
}

.hero p {
    color: #aab7c9;
    font-size: 18px;
    margin-bottom: 30px;
}

.bonus {
    color: #22d3a6;
}

.features {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 20px;
    padding: 30px;
}

.feature {
    background: #13243a;
    padding: 30px;
    border-radius: 12px;
    width: 250px;
    text-align: center;
}

footer {
    text-align: center;
    padding: 25px;
    color: #8896aa;
}

/* POPUP */
.popup-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,.85);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 9999;
    padding: 15px;
}

.popup-box {
    background: #13243a;
    border: 2px solid #20d6a0;
    border-radius: 18px;
    padding: 40px 25px;
    text-align: center;
    max-width: 420px;
    width: 100%;
    position: relative;
    animation: popupShow .4s ease;
}

@keyframes popupShow {
    from {
        transform: scale(.7);
        opacity: 0;
    }
    to {
        transform: scale(1);
        opacity: 1;
    }
}

.gift {
    font-size: 55px;
    margin-bottom: 15px;
}

.popup-box h2 {
    font-size: 28px;
    color: #20d6a0;
    margin-bottom: 15px;
}

.popup-box p {
    color: #c4d0df;
    line-height: 1.6;
    margin-bottom: 25px;
}

.popup-btn {
    display: block;
    background: #20d6a0;
    color: #071b19;
    padding: 15px;
    border-radius: 8px;
    font-weight: bold;
    text-decoration: none;
    font-size: 17px;
}

.close-btn {
    position: absolute;
    right: 15px;
    top: 10px;
    font-size: 28px;
    cursor: pointer;
    color: white;
}

.popup-note {
    font-size: 11px;
    margin-top: 15px;
    color: #8493a8;
}

@media(max-width:600px) {
    .hero h1 {
        font-size: 32px;
    }
    header {
        padding: 18px;
    }
    nav a {
        margin-left: 8px;
        font-size: 13px;
    }
}
</style>
</head>

<body>

<header>
    <div class="logo">CRYPTO<span style="color:white">X</span></div>
    <nav>
        <a href="index.php">Home</a>
        <a href="<?php echo htmlspecialchars($login_url); ?>">Login</a>
        <a class="btn" href="<?php echo htmlspecialchars($register_url); ?>">Register</a>
    </nav>
</header>

<section class="hero">
    <h1>Welcome To <span class="bonus">CryptoX</span></h1>
    <p>Your gateway to the world of cryptocurrency trading.</p>
    <a href="<?php echo htmlspecialchars($register_url); ?>" class="btn">
        Get Started
    </a>
</section>

<section class="features">
    <div class="feature">
        <h2>🔒 Secure</h2>
        <p>Security-focused platform.</p>
    </div>

    <div class="feature">
        <h2>💰 Crypto</h2>
        <p>Explore cryptocurrency markets.</p>
    </div>

    <div class="feature">
        <h2>🎁 Welcome Bonus</h2>
        <p>Eligible new users can receive 10 USDT.</p>
    </div>
</section>

<footer>
    © <?php echo date("Y"); ?> CryptoX. All Rights Reserved.
</footer>

<!-- REGISTRATION BONUS POPUP -->
<div class="popup-overlay" id="bonusPopup">
    <div class="popup-box">

        <span class="close-btn" onclick="closePopup()">×</span>

        <div class="gift">🎁</div>

        <h2>Get 10 USDT Bonus!</h2>

        <p>
            Register Now & Get 10 USDT Bonus.
            Join our crypto platform today!
        </p>

        <a href="<?php echo htmlspecialchars($register_url); ?>"
           class="popup-btn">
            REGISTER NOW
        </a>

        <div class="popup-note">
            Registration bonus subject to eligibility
            and platform terms.
        </div>

    </div>
</div>

<script>
function closePopup() {
    document.getElementById("bonusPopup").style.display = "none";
}

// Show popup automatically after 1 second
window.onload = function() {
    setTimeout(function() {
        document.getElementById("bonusPopup").style.display = "flex";
    }, 1000);
};
</script>

</body>
</html>