<?php
require __DIR__ . '/config.php';
session_start();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

// ---------- Helpers ----------
function e(string $v): string {
  return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

// ---------- State ----------
$errors = [];
$done   = isset($_GET['done']);
$old    = ['name' => '', 'address' => '', 'birthday' => '', 'contact' => '', 'rsbsa' => ''];

if (empty($_SESSION['csrf'])) {
  $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// ---------- Handle form ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  foreach ($old as $key => $unused) {
    $old[$key] = trim((string)($_POST[$key] ?? ''));
  }
  $old['name'] = preg_replace('/\s+/', ' ', $old['name']);

  // Security token
  if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
    $errors[] = 'Your session expired. Please try again.';
  }

  // Full name ("Last name, First name")
  if (!preg_match('/^[\p{L} .,\'-]{3,100}$/u', $old['name']) || !preg_match('/\p{L}+[ ,]+\p{L}+/u', $old['name'])) {
    $errors[] = 'Enter your full name as: Last name, First name.';
  }

  // Address
  if (strlen($old['address']) < 5 || strlen($old['address']) > 150) {
    $errors[] = 'Enter your address (purok and barangay).';
  }

  // Birthday (must be a real date, 18 to 110 years old)
  $date = DateTime::createFromFormat('Y-m-d', $old['birthday']);
  if (!$date || $date->format('Y-m-d') !== $old['birthday']) {
    $errors[] = 'Enter your birthday.';
  } else {
    $age = $date->diff(new DateTime('today'))->y;
    if ($date > new DateTime('today') || $age < 18 || $age > 110) {
      $errors[] = 'You must be at least 18 years old to apply.';
    }
  }

  // Contact number (09XXXXXXXXX or +639XXXXXXXXX)
  $digits = preg_replace('/[\s-]/', '', $old['contact']);
  if (preg_match('/^(\+63|63|0)9\d{9}$/', $digits)) {
    $old['contact'] = '09' . substr($digits, -9);
  } else {
    $errors[] = 'Enter a valid mobile number, like 0917 123 4567.';
  }

  // RSBSA number (leave empty if you do not have one yet)
  if ($old['rsbsa'] !== '' && !preg_match('/^[0-9-]{6,25}$/', $old['rsbsa'])) {
    $errors[] = 'The RSBSA number may only contain numbers and dashes.';
  }

  // Consent
  if (empty($_POST['consent'])) {
    $errors[] = 'Please agree to the collection and processing of your personal data.';
  }

  // Save
  if (!$errors) {
    try {
      $pdo   = db();
      $exist = $pdo->prepare('SELECT 1 FROM members WHERE full_name = ? AND birthday = ? LIMIT 1');
      $exist->execute([$old['name'], $old['birthday']]);
      if ($exist->fetch()) {
        $errors[] = 'An application for this name and birthday already exists.';
      } else {
        $save = $pdo->prepare(
          'INSERT INTO members (full_name, address, birthday, contact, rsbsa_no) VALUES (?, ?, ?, ?, ?)'
        );
        $save->execute([
          $old['name'], $old['address'], $old['birthday'], $old['contact'],
          $old['rsbsa'] === '' ? null : $old['rsbsa'],
        ]);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        header('Location: signup.php?done=1');
        exit;
      }
    } catch (PDOException $ex) {
      error_log('Signup error: ' . $ex->getMessage());
      if ($ex->getCode() === '23000') {
        $errors[] = 'An application for this name and birthday already exists.';
      } elseif (DEBUG) {
        $errors[] = 'Database problem: ' . $ex->getMessage();
      } else {
        $errors[] = 'Something went wrong on our side. Please try again later.';
      }
    }
  }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1F4B2B">
    <title>Apply for membership · Palayamanan FPA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
  </head>
  <body>
    <div class="lg dark">
      <section class="lb">
        <div class="brand">
          <img src="images/logo.png" alt="Municipality of Catigbian seal">
          <div><b>Municipality of Catigbian</b><span>Province of Bohol</span></div>
        </div>
        <h1>Palayamanan Farmer-Partner's Association</h1>
        <p>Equipment registration, membership and real-time tracking system</p>
        <div class="chips">
          <span>Member records</span>
          <span>Farm land records</span>
          <span>Equipment borrowing</span>
          <span>Live GPS tracking</span>
        </div>
      </section>
      <section class="lc">
        <div class="lcard">
<?php if ($done): ?>
          <h2>Application sent</h2>
          <div class="msg good" role="status">
            Thank you! The association will review your application and contact you on your mobile number.
          </div>
          <a class="btn" href="index.html">Back to sign in</a>
<?php else: ?>
          <h2>Apply for membership</h2>
          <p class="sub">Fill in your details. The association will review your application.</p>
<?php if ($errors): ?>
          <div class="msg bad" id="msg" role="alert" style="padding:12px 14px;border-radius:12px;font-size:13px;line-height:1.5;background:rgba(179,38,30,.25);border:1px solid rgba(255,120,110,.6);color:#FFD9D5">
            <ul>
<?php foreach ($errors as $error): ?>
              <li><?= e($error) ?></li>
<?php endforeach; ?>
            </ul>
          </div>
<?php endif; ?>
          <form method="post" action="signup.php" novalidate>
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <div class="fld">
              <label for="name">Full name</label>
              <input id="name" name="name" placeholder="Last name, First name" value="<?= e($old['name']) ?>" autocomplete="name" required>
            </div>
            <div class="fld">
              <label for="address">Address</label>
              <input id="address" name="address" placeholder="Purok / Barangay" value="<?= e($old['address']) ?>" autocomplete="street-address" required>
            </div>
            <div class="row2">
              <div class="fld">
                <label for="birthday">Birthday</label>
                <input id="birthday" name="birthday" type="date" value="<?= e($old['birthday']) ?>" autocomplete="bday" required>
              </div>
              <div class="fld">
                <label for="contact">Contact number</label>
                <input id="contact" name="contact" type="tel" inputmode="tel" placeholder="09XX XXX XXXX" value="<?= e($old['contact']) ?>" autocomplete="tel" required>
              </div>
            </div>
            <div class="fld">
              <label for="rsbsa">RSBSA number</label>
              <input id="rsbsa" name="rsbsa" inputmode="numeric" placeholder="Enter your RSBSA number" value="<?= e($old['rsbsa']) ?>">
            </div>
            <label class="chk">
              <input type="checkbox" name="consent" value="1">
              <span>I agree to the collection and processing of my personal data under the Data Privacy Act of 2012 (RA 10173).</span>
            </label>
            <button type="button" class="lnk" data-open="privacy">Read the privacy notice</button>
            <button class="btn" type="submit">Submit application</button>
          </form>
          <a class="lnk" href="index.html">Back to sign in</a>
<?php endif; ?>
        </div>
      </section>
    </div>
    <dialog id="privacy" aria-label="Data privacy notice" style="width:min(520px,calc(100% - 32px))">
      <div class="box" style="text-align:left">
        <h3>Data Privacy Notice</h3>
        <p style="text-align:left">The Palayamanan Farmer-Partner's Association collects your name, address, birthday, contact number and RSBSA number only to manage membership and equipment borrowing. Your information is protected under Republic Act No. 10173 (Data Privacy Act of 2012) and can be seen only by authorized administrators.</p>
        <button type="button" class="btn full" data-close>I understand</button>
      </div>
    </dialog>
    <script>
      (function(){
        var m=document.getElementById('msg');
        if(m){m.scrollIntoView({block:'center'});}
      })();
    </script>
    <script>
      (function(){
        var d=document.getElementById('privacy');
        document.querySelectorAll('[data-open="privacy"]').forEach(function(b){
          b.addEventListener('click',function(){d.showModal();});
        });
        d.querySelectorAll('[data-close]').forEach(function(b){
          b.addEventListener('click',function(){d.close();});
        });
      })();
    </script>
  </body>
</html>