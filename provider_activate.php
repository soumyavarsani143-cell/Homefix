<?php
/**
 * HomeFix - Migrated Provider Account Activation Notice
 * 
 * Insecure account activation based only on email, phone and DOB has been disabled.
 * Migrated provider accounts remain securely locked in the database pending administrator verification.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Account Notice - HomeFix</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="css/styles.css">
</head>
<body style="min-height: 100vh; display: flex; align-items: center; justify-content: center; background: radial-gradient(circle at top right, var(--bg-secondary) 0%, var(--bg-primary) 100%); padding: 20px;">
  <div style="background: #fff; padding: 3rem 2.5rem; border-radius: 20px; box-shadow: var(--shadow-lg); max-width: 500px; width: 100%; text-align: center;">
    <div style="margin-bottom: 1.5rem; color: #b45309;">
      <i class="fa-solid fa-shield-halved" style="font-size: 3.5rem;"></i>
    </div>
    <h2 style="font-size: 1.8rem; color: var(--text-dark); margin-bottom: 0.8rem;">Account Security Notice</h2>
    <p style="color: var(--text-muted); font-size: 0.95rem; line-height: 1.6; margin-bottom: 2rem;">
      In accordance with security policies, unverified self-service activation for migrated provider accounts is disabled. Migrated accounts remain securely locked in the database until authorized activation is completed by HomeFix administration.
    </p>
    <a href="login.php" class="btn btn-primary" style="display: inline-block; padding: 0.75rem 2rem;">Return to Login</a>
  </div>
</body>
</html>
