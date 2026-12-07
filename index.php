
<?php
session_start();
require_once __DIR__ . '/db.php';

$products = [];
$dbError = false;

try {
    $result = $conn->query(
        "SELECT id, product_name, description, price, image
         FROM products
         WHERE is_available = 1
         ORDER BY id DESC
         LIMIT 6"
    );

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $products[] = $row;
        }
    }
} catch (Throwable $e) {
    $dbError = true;
}

$isLoggedIn = isset($_SESSION['user_id']);
$fullname = $_SESSION['fullname'] ?? 'Coffee Lover';
$destination = $isLoggedIn ? 'dashboard.php' : 'login.php';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#241812">
<meta name="description" content="Bean & Brew — thoughtfully brewed coffee, cozy moments, and your new favorite cup.">
<title>Bean &amp; Brew | Coffee, made with care</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">
<style>
:root{--ink:#241812;--coffee:#4b3025;--cream:#f8f3eb;--muted:#78685e;--caramel:#c58a55;--white:#fff;--line:#e9dfd4}
*{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:"DM Sans",sans-serif;color:var(--ink);background:var(--cream);line-height:1.6}
a{color:inherit;text-decoration:none}
.wrap{width:min(1160px,calc(100% - 48px));margin:auto}
header{height:82px;display:flex;align-items:center;background:rgba(248,243,235,.96);position:sticky;top:0;z-index:20;border-bottom:1px solid rgba(75,48,37,.08);backdrop-filter:blur(12px)}
.nav{display:flex;align-items:center;justify-content:space-between;gap:24px}
.brand{display:flex;align-items:center;gap:11px;font-weight:700;font-size:19px;letter-spacing:-.5px}
.brand-mark{width:40px;height:40px;border-radius:50%;display:grid;place-items:center;background:var(--ink);color:#f5d8b6;font-size:21px}
.nav-links{display:flex;align-items:center;gap:32px;color:#67564b;font-size:14px;font-weight:600}
.nav-links a:hover{color:var(--caramel)}
.nav-actions{display:flex;align-items:center;gap:12px}
.btn{display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:999px;padding:13px 22px;font:600 14px "DM Sans",sans-serif;cursor:pointer;transition:.2s}
.btn-dark{background:var(--ink);color:#fff}
.btn-dark:hover{background:#684332;transform:translateY(-2px)}
.btn-light{border:1px solid #d8c9bb;color:var(--ink);background:transparent}
.btn-light:hover{background:#efe5d9}
.menu-toggle{display:none;background:none;border:0;font-size:25px;color:var(--ink)}
.hero{position:relative;overflow:hidden;background:#241812;color:#fff;min-height:610px;display:flex;align-items:center}
.hero:before{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(27,17,12,.96) 0%,rgba(27,17,12,.82) 44%,rgba(27,17,12,.18) 100%),url("https://images.unsplash.com/photo-1442512595331-e89e73853f31?auto=format&fit=crop&w=2000&q=85") center/cover}
.hero-content{position:relative;z-index:1;padding:95px 0;max-width:650px}
.eyebrow{display:inline-flex;align-items:center;gap:10px;color:#e4b98e;text-transform:uppercase;letter-spacing:2.4px;font-size:11px;font-weight:700;margin-bottom:22px}
.eyebrow:before{content:"";width:28px;height:1px;background:currentColor}
h1,h2,h3{font-family:"Playfair Display",serif;line-height:1.12}
h1{font-size:clamp(48px,7vw,82px);letter-spacing:-2px;margin-bottom:22px}
h1 span{color:#e0ad79}
.hero p{color:#e1d5ca;font-size:17px;max-width:490px;margin-bottom:32px}
.hero-actions{display:flex;gap:13px;flex-wrap:wrap}
.hero .btn-light{border-color:rgba(255,255,255,.45);color:#fff}
.hero-note{margin-top:54px;color:#c7b7aa;font-size:12px;letter-spacing:.5px}
.hero-note strong{color:#fff;margin-right:8px}
.section{padding:92px 0}
.section-head{text-align:center;max-width:620px;margin:0 auto 42px}
.kicker{color:#a36b3e;font-size:11px;font-weight:700;letter-spacing:2.3px;text-transform:uppercase;margin-bottom:12px}
h2{font-size:clamp(34px,4vw,48px);letter-spacing:-1px;margin-bottom:14px}
.section-head p{color:var(--muted);font-size:15px}
.features{display:grid;grid-template-columns:repeat(3,1fr);gap:22px}
.feature{background:#fff;border:1px solid var(--line);border-radius:18px;padding:30px}
.feature-icon{width:48px;height:48px;border-radius:14px;background:#f4e8da;display:grid;place-items:center;font-size:23px;margin-bottom:22px}
.feature h3{font-size:22px;margin-bottom:9px}
.feature p{color:var(--muted);font-size:14px}
.menu-section{background:#efe7dc}
.product-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:22px}
.product{background:#fff;border-radius:18px;overflow:hidden;border:1px solid #e8ddd1;transition:.25s;cursor:pointer;display:block}
.product:hover{transform:translateY(-5px);box-shadow:0 16px 35px #39241614}
.product:focus-visible{outline:3px solid var(--caramel);outline-offset:4px}
.product-photo{height:205px;background:#d9c6b2;overflow:hidden}
.product-photo img{width:100%;height:100%;object-fit:cover;display:block}
.product-body{padding:21px}
.product-top{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
.product h3{font-size:21px;margin-bottom:8px}
.price{font-weight:700;color:#a36b3e;white-space:nowrap}
.product p{font-size:13px;color:var(--muted);min-height:42px}
.product-hint{display:inline-block;margin-top:14px;font-size:12px;font-weight:700;color:#a36b3e}
.empty-products{grid-column:1/-1;text-align:center;background:#fff;border:1px dashed #d4c4b5;border-radius:16px;padding:35px;color:var(--muted)}
.menu-cta{text-align:center;margin-top:36px}
.story{display:grid;grid-template-columns:1fr 1fr;align-items:center;gap:65px}
.story-image{min-height:420px;border-radius:22px;overflow:hidden;background:url("https://images.unsplash.com/photo-1445116572660-236099ec97a0?auto=format&fit=crop&w=1000&q=85") center/cover}
.story-copy p{color:var(--muted);margin:16px 0 25px;font-size:15px}
.quote{background:#2d1e17;color:#fff;padding:72px 0;text-align:center}
.quote blockquote{font:600 clamp(25px,3.5vw,39px)/1.3 "Playfair Display",serif;max-width:850px;margin:0 auto 18px}
.quote p{color:#d2bda9;font-size:13px;letter-spacing:1px}
footer{background:#1d130f;color:#e9ddd2;padding:45px 0 25px}
.footer-top{display:flex;align-items:flex-start;justify-content:space-between;gap:30px;padding-bottom:35px}
.footer-brand p{color:#b7a69a;font-size:13px;margin-top:12px;max-width:280px}
.footer-links{display:flex;gap:25px;flex-wrap:wrap;font-size:13px;color:#d2c3b8}
.footer-bottom{border-top:1px solid #ffffff1c;padding-top:20px;color:#9e8e83;font-size:12px;display:flex;justify-content:space-between;gap:15px}
@media(max-width:800px){.nav-links{gap:18px}.hero{min-height:560px}.features,.product-grid{grid-template-columns:repeat(2,1fr)}.story{gap:35px}}
@media(max-width:620px){.wrap{width:min(100% - 34px,1160px)}header{height:70px}.menu-toggle{display:block}.nav-links{display:none;position:absolute;left:0;right:0;top:70px;padding:20px 25px;background:var(--cream);border-bottom:1px solid var(--line);flex-direction:column;align-items:flex-start}.nav-links.open{display:flex}.nav-actions .btn-light{display:none}.nav-actions .btn{padding:10px 15px}.hero{min-height:570px}.hero:before{background:linear-gradient(90deg,rgba(27,17,12,.94),rgba(27,17,12,.63)),url("https://images.unsplash.com/photo-1442512595331-e89e73853f31?auto=format&fit=crop&w=1000&q=80") center/cover}.hero-content{padding:75px 0}.hero p{font-size:15px}.section{padding:68px 0}.features,.product-grid,.story{grid-template-columns:1fr}.story-image{min-height:300px;order:2}.footer-top,.footer-bottom{flex-direction:column}.product-photo{height:220px}}
</style>
</head>
<body>
<header>
  <div class="wrap nav">
    <a class="brand" href="index.php"><span class="brand-mark">☕</span><span>BEAN &amp; BREW</span></a>
    <button class="menu-toggle" id="menuToggle" aria-label="Open navigation">☰</button>
    <nav class="nav-links" id="navLinks">
      <a href="#home">Home</a>
      <a href="#about">Our Story</a>
      <a href="#menu">Our Coffee</a>
      <a href="#contact">Contact</a>
    </nav>
    <div class="nav-actions">
      <?php if ($isLoggedIn): ?>
        <a class="btn btn-light" href="dashboard.php">Hi, <?= e($fullname) ?></a>
        <a class="btn btn-dark" href="dashboard.php">Dashboard</a>
      <?php else: ?>
        <a class="btn btn-light" href="login.php">Log in</a>
        <a class="btn btn-dark" href="register.html">Get started</a>
      <?php endif; ?>
    </div>
  </div>
</header>

<main>
<section class="hero" id="home">
  <div class="wrap">
    <div class="hero-content">
      <div class="eyebrow">A little pause, a lot of flavor</div>
      <h1>Your daily cup of <span>happy.</span></h1>
      <p>Good coffee, warm moments, and a cozy place to slow down. Find your new favorite cup at Bean &amp; Brew.</p>
      <div class="hero-actions">
        <a class="btn btn-dark" style="background:#c58a55;color:#241812" href="<?= e($destination) ?>">Explore our menu <span aria-hidden="true">&nbsp;→</span></a>
        <a class="btn btn-light" href="#about">Get to know us</a>
      </div>
      <div class="hero-note"><strong>FRESHLY BREWED</strong> · MADE WITH CARE · SERVED WITH HEART</div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head">
      <div class="kicker">The Bean &amp; Brew difference</div>
      <h2>More than just a coffee run.</h2>
      <p>Every cup is an invitation to take a breath, enjoy the moment, and make an ordinary day feel a little better.</p>
    </div>
    <div class="features">
      <article class="feature">
        <div class="feature-icon">☕</div>
        <h3>Brewed with care</h3>
        <p>Thoughtfully prepared drinks made to bring out the comforting flavors you love.</p>
      </article>
      <article class="feature">
        <div class="feature-icon">🤎</div>
        <h3>Made for your moment</h3>
        <p>Whether it’s a quick pick-me-up or a slow afternoon, there’s a cup for you.</p>
      </article>
      <article class="feature">
        <div class="feature-icon">✦</div>
        <h3>Simple, lovely things</h3>
        <p>Good ingredients, friendly service, and the little details that make a visit special.</p>
      </article>
    </div>
  </div>
</section>

<section class="section menu-section" id="menu">
  <div class="wrap">
    <div class="section-head">
      <div class="kicker">A few customer favorites</div>
      <h2>Find your kind of coffee.</h2>
      <p>Take a look at what’s brewing. Click a product to continue to your account.</p>
    </div>

    <div class="product-grid">
      <?php if (!$dbError && count($products)): ?>
        <?php foreach ($products as $product): ?>
          <a class="product" href="<?= e($destination) ?>" aria-label="View <?= e($product['product_name']) ?>">
            <div class="product-photo">
              <?php if (!empty($product['image'])): ?>
                <img src="<?= e($product['image']) ?>" alt="<?= e($product['product_name']) ?>" loading="lazy">
              <?php else: ?>
                <img src="https://images.unsplash.com/photo-1504627298434-2119d6928e93?auto=format&fit=crop&w=800&q=80" alt="Freshly prepared coffee" loading="lazy">
              <?php endif; ?>
            </div>
            <div class="product-body">
              <div class="product-top">
                <h3><?= e($product['product_name']) ?></h3>
                <span class="price">₱<?= number_format((float)$product['price'], 2) ?></span>
              </div>
              <p><?= e($product['description'] ?: 'A delicious Bean & Brew favorite, prepared fresh for you.') ?></p>
              <span class="product-hint">View product →</span>
            </div>
          </a>
        <?php endforeach; ?>
      <?php elseif ($dbError): ?>
        <div class="empty-products">Our menu is getting ready. Please check back soon.</div>
      <?php else: ?>
        <div class="empty-products">Our coffee menu is being prepared. Check back soon for our latest drinks.</div>
      <?php endif; ?>
    </div>

    <div class="menu-cta">
      <a class="btn btn-dark" href="<?= e($destination) ?>">View the full menu&nbsp; →</a>
    </div>
  </div>
</section>

<section class="section" id="about">
  <div class="wrap story">
    <div class="story-image" role="img" aria-label="Cozy coffee shop interior"></div>
    <div class="story-copy">
      <div class="kicker">Our little coffee corner</div>
      <h2>Good days start with good coffee.</h2>
      <p>At Bean &amp; Brew, we believe a cup of coffee can be more than a drink. It can be a fresh start, a catch-up with friends, or a quiet moment just for you.</p>
      <p>We’re here to make those everyday moments warmer, one freshly made cup at a time.</p>
      <a class="btn btn-dark" href="<?= e($destination) ?>">Come on in&nbsp; →</a>
    </div>
  </div>
</section>

<section class="quote">
  <div class="wrap">
    <blockquote>“Take a moment. Sip something lovely. Let the day unfold.”</blockquote>
    <p>YOUR TABLE IS WAITING AT BEAN &amp; BREW</p>
  </div>
</section>
</main>

<footer id="contact">
  <div class="wrap">
    <div class="footer-top">
      <div class="footer-brand">
        <a class="brand" href="index.php"><span class="brand-mark">☕</span><span>BEAN &amp; BREW</span></a>
        <p>Fresh coffee, fresh beginnings. Thanks for making us part of your day.</p>
      </div>
      <div class="footer-links">
        <a href="#home">Home</a>
        <a href="#about">Our Story</a>
        <a href="#menu">Our Coffee</a>
        <a href="login.php">Customer login</a>
      </div>
    </div>
    <div class="footer-bottom">
      <span>© <?= date('Y') ?> Bean &amp; Brew. All rights reserved.</span>
      <span>Made with care, served with coffee. ☕</span>
    </div>
  </div>
</footer>

<script>
const toggle = document.getElementById('menuToggle');
const nav = document.getElementById('navLinks');

toggle.addEventListener('click', () => {
    nav.classList.toggle('open');
});

nav.querySelectorAll('a').forEach(link => {
    link.addEventListener('click', () => {
        nav.classList.remove('open');
    });
});
</script>
</body>
</html>
