
<?php
$pageTitle = "OneDolphins | Home";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars($pageTitle) ?></title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<header class="navbar">
    <a href="index.php" class="brand">
        <img src="assets/images/OneDolphinsLogo.svg"
             alt="OneDolphins Logo">
        <span>OneDolphins</span>
    </a>

    <nav class="nav-links">
        <a href="index.php" class="active">Home</a>
        <a href="#features">Features</a>
        <a href="#events">Events</a>
        <a href="#about">About</a>
    </nav>

    <div class="nav-auth">
        <a href="login.php" class="btn-outline">
            Login
        </a>
        <a href="register.php" class="btn-primary">
            Register
        </a>
    </div>
</header>

<main>

    <section class="hero">
        <div class="hero-content">
            <h1>
                All You Need,<br>
                Here in<br>
                <span>OneDolphins</span>
            </h1>

            <p>
                Browse and reserve university products,
                discover student organizations,
                and stay updated with events and
                announcements — all in one place.
            </p>

            <a href="login.php" class="btn-primary">
                Get Started
            </a>
        </div>

        <div class="hero-image" id="events">
            <img src="assets/images/AWSEvent.jpg"
                 alt="Featured University Event">

            <div class="event-label">
                <small>Upcoming Event</small>
                <h3>University Events</h3>
                <p>Discover our upcoming activities</p>
            </div>
        </div>
    </section>

    <section class="features" id="features">
        <h2>Everything You Need in Campus</h2>

        <p class="section-description">
            OneDolphins brings together all the
            essential university services and
            community features into one seamless
            digital platform.
        </p>

        <div class="feature-grid">

            <div class="feature-card">
                <h3>Campus Marketplace</h3>
                <p>
                    Browse and reserve official
                    university products, uniforms,
                    and supplies.
                </p>
            </div>

            <div class="feature-card">
                <h3>Organization Merchandise</h3>
                <p>
                    Shop exclusive merchandise from
                    student organizations across campus.
                </p>
            </div>

            <div class="feature-card">
                <h3>Preloved Items</h3>
                <p>
                    Buy and sell pre-owned books,
                    gadgets, and supplies.
                </p>
            </div>

            <div class="feature-card">
                <h3>Events</h3>
                <p>
                    Discover and register for university
                    and organization events.
                </p>
            </div>

            <div class="feature-card">
                <h3>Announcements</h3>
                <p>
                    Stay updated with the latest
                    university news and announcements.
                </p>
            </div>

            <div class="feature-card">
                <h3>Attendance Monitoring</h3>
                <p>
                    QR-based attendance tracking
                    for university events.
                </p>
            </div>

        </div>
    </section>

    <section class="cta">
        <h2>
            Ready to Explore Philippine
            Christian University?
        </h2>

        <p>
            Get connected with your university
            community through OneDolphins.
        </p>

        <a href="register.php" class="btn-white">
            Get Started!
        </a>
    </section>

</main>

<footer class="footer" id="about">

    <div class="footer-grid">

        <div>
            <h3>OneDolphins</h3>
            <p>
                The centralized web platform for
                University Stores, Student Organizations,
                and Event Announcements.
            </p>
        </div>

        <div>
            <h3>Platform</h3>
            <a href="#features">Marketplace</a>
            <a href="#features">Organizations</a>
            <a href="#events">Events</a>
            <a href="#features">Announcements</a>
        </div>

        <div>
            <h3>University</h3>
            <a href="#about">About Us</a>
            <a href="#about">Contact</a>
            <a href="admin/login.php">Administrator Login</a>
        </div>

        <div>
            <h3>Legal</h3>
            <a href="#about">Privacy Policy</a>
            <a href="#about">Terms & Conditions</a>
        </div>

    </div>

    <p class="copyright">
        &copy; <?= date("Y") ?> OneDolphins.
        All rights reserved.
    </p>

</footer>

</body>
</html>
