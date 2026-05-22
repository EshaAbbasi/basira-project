<?php
session_start();

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <title>Basira - AI Shopping Companion</title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap"
          rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <!-- Main CSS -->
    <link rel="stylesheet" href="<?= basePath('/styles.css') ?>">

    <script>
        (function () {
            var t = localStorage.getItem('basira-theme') || 'dark';

            if (t === 'light') {
                document.documentElement.classList.add('light');
            }
        })();
    </script>

    <style>
        html,
        body {
            overflow: hidden;
            height: 100%;
            margin: 0;
            padding: 0;
        }

        .icon-btn {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: transparent;
            color: #9d174d;
            text-decoration: none;
            transition: 0.25s ease;
            font-size: 16px;
        }

        .icon-btn:hover {
            background: #fce7f3;
            transform: translateY(-1px);
        }
    </style>
</head>

<body>

<div class="carousel-wrapper">

    <!-- NAVBAR -->
    <nav class="navbar">
        <div class="nav-container">

            <a href="<?= basePath('/index.php') ?>" class="nav-logo">
                <img src="<?= basePath('/images/basira-logo.png') ?>"
                     class="nav-logo-img"
                     alt="Basira">
            </a>

            <div class="nav-links">

                <a href="<?= basePath('/pages/user/login.php') ?>"
                   class="nav-link">
                    Login
                </a>

                <a href="<?= basePath('/pages/user/register.php') ?>"
                   class="nav-link btn btn-primary btn-sm">
                    Register
                </a>

                <a href="<?= basePath('/pages/admin/login.php') ?>"
                   class="icon-btn"
                   title="Admin Login">
                    <i class="fa-solid fa-key"></i>
                </a>

            </div>
        </div>
    </nav>

    <!-- SLIDER -->
    <div class="carousel-track" id="carouselTrack">

        <!-- Slide 1 -->
        <section class="carousel-slide">
            <div class="glow"
                 style="left:50%;top:33%;width:500px;height:500px;
                 background:rgba(112,123,109,0.2);
                 transform:translateX(-50%)"></div>

            <div style="position:relative;z-index:1;max-width:40rem;text-align:center">

                <span class="carousel-pill">
                    Welcome to Basira
                </span>

                <h1 class="carousel-heading">
                    Your AI-Driven<br>
                    <span class="highlight">Shopping Companion</span>
                </h1>

                <p class="carousel-text">
                    We help you make smarter, healthier,
                    and more sustainable purchasing decisions.
                    
                </p>

            </div>
        </section>

        <!-- Slide 2 -->
        <section class="carousel-slide">

            <div class="glow"
                 style="right:25%;top:25%;width:400px;height:400px;
                 background:rgba(191,137,127,0.15)">
            </div>

            <div style="position:relative;z-index:1;width:100%;
                        max-width:48rem;margin:0 auto;
                        display:flex;flex-direction:column;align-items:center">

                <div class="text-center" style="margin-bottom:2rem">

                    <h2 class="carousel-heading" style="font-size:2rem">
                        See how it <span class="highlight">works</span>
                    </h2>

                    <p class="carousel-text" style="margin:0.75rem auto 0">
                        Analyze any product instantly.
                        Get sustainability scores,
                        health risk flags,
                        and certifications at a glance.
                    </p>
                </div>

                <!-- Laptop -->
                <div style="width:100%">
                    <div class="laptop">

                        <div class="laptop-screen">
                            <div class="laptop-inner">

                                <div class="laptop-topbar">
                                    <span class="laptop-topbar-brand">Basira</span>

                                    <div class="laptop-topbar-nav">
                                        <span>Products</span>
                                        <span>Compare</span>
                                        <span>Profile</span>
                                    </div>
                                </div>

                                <div class="laptop-content">

                                    <div class="laptop-product-title">
                                        <div class="label">Product Analysis</div>
                                        <div class="name">Organic Olive Oil</div>
                                        <div class="brand">Green Valley</div>
                                    </div>

                                    <div class="laptop-grid">

                                        <!-- Sustainability -->
                                        <div class="laptop-card">
                                            <div class="laptop-card-header">
                                                <div class="laptop-card-icon green">&#9752;</div>
                                                <span class="laptop-card-label">Sustainability</span>
                                            </div>

                                            <div>
                                                <span class="laptop-score green">87</span>
                                                <span class="laptop-score-max">/100</span>
                                            </div>

                                            <div class="laptop-bar">
                                                <div class="laptop-bar-fill"
                                                     style="width:87%"></div>
                                            </div>

                                            <div style="margin-top:0.375rem">
                                                <span class="laptop-dot green"></span>
                                                <span class="laptop-dot-text green">Safe</span>
                                            </div>
                                        </div>

                                        <!-- Health -->
                                        <div class="laptop-card">
                                            <div class="laptop-card-header">
                                                <div class="laptop-card-icon rose">&#9829;</div>
                                                <span class="laptop-card-label">Health Flags</span>
                                            </div>

                                            <div class="laptop-row">
                                                <span class="lbl">Allergens</span>
                                                <span class="val green">None</span>
                                            </div>

                                            <div class="laptop-row">
                                                <span class="lbl">Chemicals</span>
                                                <span class="val green">None</span>
                                            </div>

                                            <div class="laptop-row">
                                                <span class="lbl">Recyclable</span>
                                                <span class="val green">Yes</span>
                                            </div>

                                            <div style="margin-top:0.375rem">
                                                <span class="laptop-dot green"></span>
                                                <span class="laptop-dot-text green">Safe</span>
                                            </div>
                                        </div>

                                    </div>

                                    <div class="laptop-tags">
                                        <span class="laptop-tag">Organic</span>
                                        <span class="laptop-tag">Fair Trade</span>
                                        <span class="laptop-tag">Low Carbon</span>
                                    </div>

                                </div>
                            </div>
                        </div>

                        <div class="laptop-chin"></div>
                        <div class="laptop-base"></div>

                    </div>
                </div>
            </div>
        </section>

        <!-- Slide 3 -->
        <section class="carousel-slide">
            <div class="glow"
                 style="left:33%;top:25%;width:400px;height:400px;
                 background:rgba(112,123,109,0.15)">
            </div>

            <div style="position:relative;z-index:1;max-width:48rem;
                        margin:0 auto;display:flex;
                        flex-direction:column;align-items:center">

                <div class="text-center" style="margin-bottom:2rem">
                    <h2 class="carousel-heading" style="font-size:2rem">
                        Know what you're <span class="highlight">buying</span>
                    </h2>

                    <p class="carousel-text" style="margin:0.75rem auto 0">
                        Every product is scored on two critical dimensions.
                    </p>
                </div>

                <div class="feature-grid">

                    <div class="feature-card">
                        <div class="feature-icon green">&#9752;</div>
                        <h3 class="feature-title">Sustainability</h3>
                        <p class="feature-desc">
                            Carbon footprint, recyclability,
                            ethical sourcing and certifications.
                        </p>
                    </div>

                    <div class="feature-card">
                        <div class="feature-icon rose">&#9829;</div>
                        <h3 class="feature-title">Health Safety</h3>
                        <p class="feature-desc">
                            Allergens, harmful chemicals
                            and dangerous additives.
                        </p>
                    </div>

                </div>
            </div>
        </section>

        <!-- Slide 4 -->
        <section class="carousel-slide">
            <div class="glow"
                 style="right:33%;bottom:25%;
                 width:400px;height:400px;
                 background:rgba(191,137,127,0.1)">
            </div>

            <div style="position:relative;z-index:1;
                        max-width:48rem;margin:0 auto;
                        display:flex;flex-direction:column;
                        align-items:center">

                <div class="text-center" style="margin-bottom:2rem">

                    <h2 class="carousel-heading" style="font-size:2rem">
                        Everything you <span class="highlight">need</span>
                    </h2>

                    <p class="carousel-text" style="margin:0.75rem auto 0">
                        Powerful tools to shop consciously,
                        all in one place.
                    </p>

                </div>

                <div class="mini-feature-grid">

                    <div class="mini-feature">
                        <div class="mini-feature-icon">🔍</div>
                        <div>
                            <div class="mini-feature-title">Search & Analysis</div>
                            <div class="mini-feature-desc">
                                Find products and analyize your products
                            </div>
                        </div>
                    </div>

                    <div class="mini-feature">
                        <div class="mini-feature-icon">📊</div>
                        <div>
                            <div class="mini-feature-title">AI Assistant</div>
                            <div class="mini-feature-desc">
                                AI help on your preferences
                            </div>
                        </div>
                    </div>

                    <div class="mini-feature">
                        <div class="mini-feature-icon">🛡️</div>
                        <div>
                            <div class="mini-feature-title">Traffic Light System</div>
                            <div class="mini-feature-desc">
                                Instant safe/caution/unsafe ratings
                            </div>
                        </div>
                    </div>

                    <div class="mini-feature">
                        <div class="mini-feature-icon">🌿</div>
                        <div>
                            <div class="mini-feature-title">Sustainability Score</div>
                            <div class="mini-feature-desc">
                                Get instant sustainability scores for every product
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </section>

        <!-- Slide 5 -->
        <section class="carousel-slide">

            <div class="glow"
                 style="left:50%;top:50%;
                 width:600px;height:600px;
                 background:rgba(112,123,109,0.2);
                 transform:translate(-50%,-50%)">
            </div>

            <div style="position:relative;
                        z-index:1;
                        max-width:28rem;
                        text-align:center">

                <h2 class="carousel-heading">
                    Ready to start?
                </h2>

                <p class="carousel-text">
                    Join Basira and make every purchase count.
                    It’s free to get started.
                </p>

               

              

            </div>
        </section>

    </div>

    <!-- Arrows -->
    <button class="carousel-arrow carousel-arrow-left hidden"
            id="carouselLeft">
        &lsaquo;
    </button>

    <button class="carousel-arrow carousel-arrow-right"
            id="carouselRight">
        &rsaquo;
    </button>

    <!-- Footer -->
    <div class="carousel-footer">

        <div class="carousel-dots">
            <button class="carousel-dot active"></button>
            <button class="carousel-dot"></button>
            <button class="carousel-dot"></button>
            <button class="carousel-dot"></button>
            <button class="carousel-dot"></button>
        </div>

        <a href="<?= basePath('/pages/user/register.php') ?>"
           class="cta-btn"
           id="carouselCta"
           style="display:none;padding:0.625rem 1.5rem;
                  font-size:0.875rem;border-radius:9999px;">
            Get Started →
        </a>

    </div>

</div>

<!-- JS -->
<script src="<?= basePath('/js/carousel.js') ?>"></script>

</body>
</html>
