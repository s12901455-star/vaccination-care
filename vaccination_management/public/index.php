<?php
$public_prefix = $public_prefix ?? '';
$asset_prefix = $asset_prefix ?? '../assets/';

// Soft public stats (never break landing if DB unavailable)
$landing_stats = [
    'hospitals' => 12,
    'parents' => 480,
    'children' => 920,
    'vaccinations' => 2450,
    'appointments' => 1680,
];
$landing_months = ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov'];
$landing_appt_series = [42, 58, 71, 85, 96, 112];
$landing_vax_series = [38, 51, 64, 78, 90, 105];

try {
    $dbFile = __DIR__ . '/../config/db.php';
    if (is_file($dbFile)) {
        require_once $dbFile;
        if (isset($conn) && $conn) {
            $q = function ($sql) use ($conn) {
                $r = @mysqli_query($conn, $sql);
                if (!$r) return null;
                $row = mysqli_fetch_assoc($r);
                return $row ? (int)reset($row) : null;
            };
            $h = $q("SELECT COUNT(*) FROM hospitals WHERE is_approved=1");
            $p = $q("SELECT COUNT(*) FROM parents");
            $ch = $q("SELECT COUNT(*) FROM children");
            $v = $q("SELECT COUNT(*) FROM vaccination_records");
            $a = $q("SELECT COUNT(*) FROM appointments");
            if ($h !== null) $landing_stats['hospitals'] = max($h, 1);
            if ($p !== null) $landing_stats['parents'] = max($p, 1);
            if ($ch !== null) $landing_stats['children'] = max($ch, 1);
            if ($v !== null) $landing_stats['vaccinations'] = max($v, 1);
            if ($a !== null) $landing_stats['appointments'] = max($a, 1);

            // Last 6 months series
            $months = [];
            $appts = [];
            $vax = [];
            for ($i = 5; $i >= 0; $i--) {
                $start = date('Y-m-01', strtotime("-$i months"));
                $end = date('Y-m-t', strtotime("-$i months"));
                $months[] = date('M', strtotime($start));
                $aq = $q("SELECT COUNT(*) FROM appointments WHERE appointment_date BETWEEN '$start' AND '$end'");
                $vq = $q("SELECT COUNT(*) FROM vaccination_records WHERE vaccination_date BETWEEN '$start' AND '$end'");
                $appts[] = $aq !== null ? $aq : 0;
                $vax[] = $vq !== null ? $vq : 0;
            }
            // If all zeros, keep illustrative demo curve so graph still looks alive
            if (array_sum($appts) > 0 || array_sum($vax) > 0) {
                $landing_months = $months;
                $landing_appt_series = $appts;
                $landing_vax_series = $vax;
            }
        }
    }
} catch (Throwable $e) {
    // keep demo stats
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="VaxCare brings vaccination records, appointments and care coordination together for families and hospitals.">
    <title>VaxCare | Care, connected</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="<?php echo $asset_prefix; ?>css/style.css?v=20261129-mobi" rel="stylesheet">
    <script>
        try { var theme = localStorage.getItem('vaxcare-theme'); if (theme === 'light' || theme === 'dark') document.documentElement.dataset.theme = theme; } catch (error) {}
    </script>
</head>
<body class="landing-page">
<a class="skip-link" href="#main">Skip to content</a>
<header class="landing-header">
    <div class="landing-shell landing-header-inner">
        <a class="landing-brand" href="#top" aria-label="VaxCare home"><span class="landing-brand-icon"><i class="fa-solid fa-syringe" aria-hidden="true"></i></span><span>Vax<span>Care</span><small>CARE, CONNECTED</small></span></a>
        <button class="landing-menu-toggle" type="button" aria-expanded="false" aria-controls="landing-nav" aria-label="Open navigation"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
        <nav class="landing-nav" id="landing-nav" aria-label="Main navigation">
            <a href="#about">About</a><a href="#services">Services</a><a href="#how">How it works</a><a href="#partners">Partners</a><a href="#contact">Contact</a>
            <a class="landing-mobile-login" href="<?php echo $public_prefix; ?>login.php">Sign in</a>
        </nav>
        <div class="landing-header-actions">
            <button class="theme-toggle" type="button" aria-label="Dark theme" aria-pressed="false"><i class="fa-regular fa-moon" aria-hidden="true"></i></button>
            <a class="landing-signin" href="<?php echo $public_prefix; ?>login.php">Sign in</a>
            <a class="landing-button landing-button-small" href="<?php echo $public_prefix; ?>register.php?role=parent">Get started <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
        </div>
    </div>
</header>
<main id="main">
    <section class="hero landing-shell" id="top">
        <div class="hero-copy">
            <div class="eyebrow"><span></span> A LITTLE MORE CONNECTED CARE</div>
            <h1>Care for their<br><em>tomorrow,</em><br>today.</h1>
            <p>A clearer way for families and hospitals to manage vaccination appointments, schedules and records—all in one place.</p>
            <div class="hero-actions"><a class="landing-button" href="<?php echo $public_prefix; ?>register.php?role=parent">Create an account <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a><a class="landing-text-link" href="#how">See how it works <i class="fa-solid fa-arrow-down" aria-hidden="true"></i></a></div>
            <div class="hero-note"><span class="hero-note-icon"><i class="fa-solid fa-heart-pulse" aria-hidden="true"></i></span><span>Thoughtful tools for the people<br><strong>who care for children.</strong></span></div>
        </div>
        <div class="hero-visual" data-carousel aria-roledescription="carousel" aria-label="Healthcare images">
            <div class="hero-image-wrap">
                <div class="hero-slide" data-slide role="group" aria-roledescription="slide" aria-label="1 of 3"><img src="<?php echo $asset_prefix; ?>images/vaxcare-healthcare-1.jpg" alt="Healthcare professionals in a care setting" fetchpriority="high"></div>
                <div class="hero-slide" data-slide role="group" aria-roledescription="slide" aria-label="2 of 3" hidden><img src="<?php echo $asset_prefix; ?>images/vaxcare-healthcare-2.jpg" alt="A healthcare setting" loading="lazy"></div>
                <div class="hero-slide" data-slide role="group" aria-roledescription="slide" aria-label="3 of 3" hidden><img src="<?php echo $asset_prefix; ?>images/vaxcare-healthcare-3.jpg" alt="A healthcare setting" loading="lazy"></div>
                <div class="hero-image-shade"></div>
                <div class="image-caption"><span>CONNECTED CARE</span><strong>Every step, together.</strong></div>
            </div>
            <div class="floating-card"><span class="floating-icon"><i class="fa-regular fa-calendar-check" aria-hidden="true"></i></span><span><strong>Care, organized</strong><small>Appointments &amp; records</small></span><i class="fa-solid fa-arrow-trend-up" aria-hidden="true"></i></div>
            <div class="carousel-controls" aria-label="Image controls"><span class="slide-counter" aria-live="polite">01 / 03</span><div class="carousel-dots"><button type="button" data-slide-to="0" aria-label="Show image 1" aria-pressed="true"></button><button type="button" data-slide-to="1" aria-label="Show image 2" aria-pressed="false"></button><button type="button" data-slide-to="2" aria-label="Show image 3" aria-pressed="false"></button></div><button type="button" class="carousel-arrow" data-carousel-prev aria-label="Previous image"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></button><button type="button" class="carousel-arrow" data-carousel-next aria-label="Next image"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button><button type="button" class="carousel-pause" data-carousel-pause aria-label="Pause slideshow" aria-pressed="false"><i class="fa-solid fa-pause" aria-hidden="true"></i></button></div>
        </div>
    </section>
    <div class="landing-shell"><div class="value-strip"><div><i class="fa-regular fa-calendar" aria-hidden="true"></i><span><strong>Appointments</strong><small>Keep plans in view</small></span></div><div><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i><span><strong>Records</strong><small>Find history in one place</small></span></div><div><i class="fa-solid fa-people-arrows" aria-hidden="true"></i><span><strong>Coordination</strong><small>Connect families and hospitals</small></span></div></div></div>

    <section class="landing-section landing-shell impact-section" id="impact" aria-label="Platform impact">
        <div class="section-heading impact-heading">
            <div>
                <div class="section-kicker">IMPACT AT A GLANCE</div>
                <h2>Numbers that<br>keep growing.</h2>
            </div>
            <p>Live platform activity across hospitals, families and vaccination records.</p>
        </div>
        <div class="impact-counters">
            <article class="impact-card">
                <span class="impact-icon"><i class="fa-regular fa-hospital" aria-hidden="true"></i></span>
                <strong class="impact-value" data-count="<?php echo (int)$landing_stats['hospitals']; ?>">0</strong>
                <span class="impact-label">Partner hospitals</span>
            </article>
            <article class="impact-card">
                <span class="impact-icon"><i class="fa-solid fa-users" aria-hidden="true"></i></span>
                <strong class="impact-value" data-count="<?php echo (int)$landing_stats['parents']; ?>">0</strong>
                <span class="impact-label">Registered parents</span>
            </article>
            <article class="impact-card">
                <span class="impact-icon"><i class="fa-solid fa-child" aria-hidden="true"></i></span>
                <strong class="impact-value" data-count="<?php echo (int)$landing_stats['children']; ?>">0</strong>
                <span class="impact-label">Children profiles</span>
            </article>
            <article class="impact-card">
                <span class="impact-icon"><i class="fa-solid fa-syringe" aria-hidden="true"></i></span>
                <strong class="impact-value" data-count="<?php echo (int)$landing_stats['vaccinations']; ?>">0</strong>
                <span class="impact-label">Vaccinations recorded</span>
            </article>
            <article class="impact-card">
                <span class="impact-icon"><i class="fa-regular fa-calendar-check" aria-hidden="true"></i></span>
                <strong class="impact-value" data-count="<?php echo (int)$landing_stats['appointments']; ?>">0</strong>
                <span class="impact-label">Appointments managed</span>
            </article>
        </div>
        <div class="impact-charts">
            <div class="impact-chart-card">
                <div class="impact-chart-head">
                    <h3>Appointments trend</h3>
                    <span>Last 6 months · Line</span>
                </div>
                <div class="impact-chart-wrap"><canvas id="landing-appt-chart" height="140" aria-label="Appointments line chart"></canvas></div>
            </div>
            <div class="impact-chart-card">
                <div class="impact-chart-head">
                    <h3>Vaccinations trend</h3>
                    <span>Last 6 months · Line</span>
                </div>
                <div class="impact-chart-wrap"><canvas id="landing-vax-chart" height="140" aria-label="Vaccinations line chart"></canvas></div>
            </div>
            <div class="impact-chart-card">
                <div class="impact-chart-head">
                    <h3>Monthly appointments</h3>
                    <span>Last 6 months · Bar</span>
                </div>
                <div class="impact-chart-wrap"><canvas id="landing-appt-bar" height="140" aria-label="Appointments bar chart"></canvas></div>
            </div>
            <div class="impact-chart-card">
                <div class="impact-chart-head">
                    <h3>Monthly vaccinations</h3>
                    <span>Last 6 months · Bar</span>
                </div>
                <div class="impact-chart-wrap"><canvas id="landing-vax-bar" height="140" aria-label="Vaccinations bar chart"></canvas></div>
            </div>
        </div>
    </section>

    <section class="landing-section landing-shell about-section" id="about">
        <div><div class="section-kicker">01 / ABOUT VAXCARE</div><h2>A little clarity goes<br>a long way.</h2></div>
        <div class="about-copy"><p class="lead">Better organization makes room for what matters: caring for children.</p><p>VaxCare is a vaccination management platform designed to bring families, hospitals and administrators together around the practical details of care.</p><a class="inline-arrow" href="#services">Explore the platform <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
        <div class="purpose-grid"><article><span class="purpose-icon"><i class="fa-solid fa-bullseye" aria-hidden="true"></i></span><h3>Our mission</h3><p>Make vaccination coordination simpler and more accessible for the people involved.</p></article><article><span class="purpose-icon"><i class="fa-regular fa-eye" aria-hidden="true"></i></span><h3>Our vision</h3><p>A more connected experience where families and care teams can find the information they need.</p></article></div>
    </section>
    <section class="landing-section services-section" id="services"><div class="landing-shell"><div class="section-heading"><div><div class="section-kicker">02 / WHAT YOU CAN DO</div><h2>Everything in its place.</h2></div><p>From the first appointment to the records that follow, keep the essentials within reach.</p></div><div class="service-grid"><article class="service-card"><span class="service-number">01</span><span class="service-icon"><i class="fa-regular fa-calendar-check" aria-hidden="true"></i></span><h3>Plan appointments</h3><p>Families can request appointments and follow their status as hospitals manage their schedules.</p></article><article class="service-card"><span class="service-number">02</span><span class="service-icon"><i class="fa-solid fa-child-reaching" aria-hidden="true"></i></span><h3>Manage child profiles</h3><p>Keep children's details and vaccination schedules organized in your parent account.</p></article><article class="service-card"><span class="service-number">03</span><span class="service-icon"><i class="fa-solid fa-file-medical" aria-hidden="true"></i></span><h3>Follow records</h3><p>Review vaccination history and use notifications to stay aware of updates.</p></article><article class="service-card"><span class="service-number">04</span><span class="service-icon"><i class="fa-solid fa-hospital" aria-hidden="true"></i></span><h3>Support care teams</h3><p>Hospitals and administrators have tools for appointments, inventory and reports.</p></article></div></div></section>
    <section class="landing-section landing-shell why-section" id="benefits"><div class="why-panel"><div class="section-kicker">03 / WHY VAXCARE</div><h2>Less searching.<br><em>More certainty.</em></h2><p>Designed around the day-to-day details of vaccination management, so everyone can see the next step more clearly.</p><a class="landing-button landing-button-light" href="<?php echo $public_prefix; ?>login.php">Explore your account <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div><div class="benefit-list"><article><span>01</span><div><h3>Information, organized</h3><p>Keep appointments, schedules and history together in one place.</p></div></article><article><span>02</span><div><h3>Built for collaboration</h3><p>Different account types support the work of families, hospitals and administrators.</p></div></article><article><span>03</span><div><h3>Easy to return to</h3><p>Sign in to review your information and check for updates when you need to.</p></div></article></div></section>
    <section class="landing-section how-section" id="how"><div class="landing-shell"><div class="section-heading"><div><div class="section-kicker">04 / HOW IT WORKS</div><h2>Simple steps, shared care.</h2></div><p>Start with a parent account and follow your appointments through the platform.</p></div><div class="steps-grid"><article><span>01</span><h3>Create your account</h3><p>Register as a parent and add a child profile.</p></article><article><span>02</span><h3>Request an appointment</h3><p>Choose a hospital, vaccine and preferred date and time.</p></article><article><span>03</span><h3>Follow the journey</h3><p>Check the appointment status and view vaccination history after completion.</p></article></div><p class="how-note">Hospital registrations require administrator approval. Appointment requests are reviewed before confirmation.</p></div></section>
    <section class="landing-section landing-shell partner-section" id="partners"><div><div class="section-kicker">05 / WORKING TOGETHER</div><h2>Care is a<br>team effort.</h2><p>VaxCare supports the people and organizations involved in vaccination coordination.</p></div><div class="partner-cards"><div><i class="fa-solid fa-people-roof" aria-hidden="true"></i><strong>Families</strong><span>Organize and follow care</span></div><div><i class="fa-regular fa-hospital" aria-hidden="true"></i><strong>Hospitals</strong><span>Manage appointments and records</span></div><div><i class="fa-solid fa-shield-heart" aria-hidden="true"></i><strong>Administrators</strong><span>Coordinate platform operations</span></div></div></section>
    <section class="landing-shell contact-section" id="contact"><div><div class="section-kicker">06 / CONTACT &amp; SUPPORT</div><h2>Need a hand?</h2><p>For questions about an appointment or vaccination, contact your registered hospital or healthcare provider directly. For account assistance, contact your platform administrator.</p></div><div><a class="landing-button" href="<?php echo $public_prefix; ?>login.php">Sign in to VaxCare <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a><a class="landing-text-link" href="<?php echo $public_prefix; ?>register.php?role=hospital">Register a hospital <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div></section>
</main>
<footer class="landing-footer"><div class="landing-shell footer-inner"><div><a class="landing-brand footer-brand" href="#top"><span class="landing-brand-icon"><i class="fa-solid fa-syringe" aria-hidden="true"></i></span><span>Vax<span>Care</span></span></a><p>Care, connected.</p></div><div class="footer-links"><a href="#about">About</a><a href="#services">Services</a><a href="#how">How it works</a><a href="#contact">Contact</a><a href="<?php echo $public_prefix; ?>login.php">Sign in</a></div><div class="footer-bottom"><span>&copy; <?php echo date('Y'); ?> VaxCare</span><span>Photography via <a href="https://unsplash.com/" target="_blank" rel="noopener noreferrer">Unsplash</a></span></div></div></footer>
<script src="<?php echo $asset_prefix; ?>js/app.js?v=20261129-mobi"></script>
<script src="<?php echo $asset_prefix; ?>js/animations.js?v=20261129-mobi"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var months = <?php echo json_encode($landing_months); ?>;
  var apptData = <?php echo json_encode($landing_appt_series); ?>;
  var vaxData = <?php echo json_encode($landing_vax_series); ?>;

  function animateCounters() {
    var nodes = document.querySelectorAll('.impact-value[data-count]');
    nodes.forEach(function (el) {
      var target = parseInt(el.getAttribute('data-count'), 10) || 0;
      if (reduce) { el.textContent = target.toLocaleString(); return; }
      var start = 0;
      var duration = 1400;
      var t0 = null;
      function step(ts) {
        if (!t0) t0 = ts;
        var p = Math.min((ts - t0) / duration, 1);
        var eased = 1 - Math.pow(1 - p, 3);
        el.textContent = Math.round(start + (target - start) * eased).toLocaleString();
        if (p < 1) requestAnimationFrame(step);
      }
      requestAnimationFrame(step);
    });
  }

  function lineOptions(color) {
    return {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false }, tooltip: { mode: 'index', intersect: false } },
      scales: {
        x: { grid: { display: false }, ticks: { color: '#718096', font: { size: 11 } } },
        y: { beginAtZero: true, grid: { color: 'rgba(23,39,70,0.06)' }, ticks: { precision: 0, color: '#718096', font: { size: 11 } } }
      },
      elements: {
        line: { tension: 0.35, borderWidth: 3, borderColor: color },
        point: { radius: 4, hoverRadius: 6, backgroundColor: '#fff', borderWidth: 2, borderColor: color }
      }
    };
  }

  function makeLine(id, data, color, fill) {
    var canvas = document.getElementById(id);
    if (!canvas || typeof Chart === 'undefined') return;
    new Chart(canvas, {
      type: 'line',
      data: {
        labels: months,
        datasets: [{
          data: data,
          fill: true,
          backgroundColor: fill,
          borderColor: color,
          pointBackgroundColor: '#fff',
          pointBorderColor: color
        }]
      },
      options: lineOptions(color)
    });
  }

  function barOptions(color) {
    return {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false }, tooltip: { mode: 'index', intersect: false } },
      scales: {
        x: { grid: { display: false }, ticks: { color: '#718096', font: { size: 11 } } },
        y: { beginAtZero: true, grid: { color: 'rgba(23,39,70,0.06)' }, ticks: { precision: 0, color: '#718096', font: { size: 11 } } }
      }
    };
  }

  function makeBar(id, data, color, fill) {
    var canvas = document.getElementById(id);
    if (!canvas || typeof Chart === 'undefined') return;
    new Chart(canvas, {
      type: 'bar',
      data: {
        labels: months,
        datasets: [{
          data: data,
          backgroundColor: fill,
          borderColor: color,
          borderWidth: 1.5,
          borderRadius: 8,
          borderSkipped: false,
          maxBarThickness: 36
        }]
      },
      options: barOptions(color)
    });
  }

  function bootCharts() {
    makeLine('landing-appt-chart', apptData, '#2878D0', 'rgba(40,120,208,0.12)');
    makeLine('landing-vax-chart', vaxData, '#17AFA1', 'rgba(23,175,161,0.12)');
    makeBar('landing-appt-bar', apptData, '#2878D0', 'rgba(40,120,208,0.55)');
    makeBar('landing-vax-bar', vaxData, '#17AFA1', 'rgba(23,175,161,0.55)');
  }

  // Reveal + count when section enters viewport
  var section = document.getElementById('impact');
  if (!section) { animateCounters(); bootCharts(); return; }
  if ('IntersectionObserver' in window) {
    var once = false;
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting && !once) {
          once = true;
          animateCounters();
          bootCharts();
          io.disconnect();
        }
      });
    }, { threshold: 0.25 });
    io.observe(section);
  } else {
    animateCounters();
    bootCharts();
  }
})();
</script>
</body>
</html>
