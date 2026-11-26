<?php
require_once "../includes/lang.php";
require "../config/database.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? "");
    $password = trim($_POST["password"] ?? "");

    $sql = "SELECT * FROM users WHERE username = ?";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user["password"])) {
        $_SESSION["user_id"] = $user["user_id"];
        $_SESSION["username"] = $user["username"];

        header("Location: ../dashboard/index.php");
        exit;
    } else {
        $error = $lang['err_invalid_credentials'];
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo $current_lang; ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($lang['login_title']); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .login-wrapper {
            max-width: 380px;
            margin: 5rem auto;
        }
    </style>
</head>
<body>

<div class="login-wrapper">
    <div class="login-lang-bar">
        <a href="<?php echo get_lang_url('en'); ?>" class="<?php echo $current_lang === 'en' ? 'active' : ''; ?>">English</a>
        <a href="<?php echo get_lang_url('am'); ?>" class="<?php echo $current_lang === 'am' ? 'active' : ''; ?>">አማርኛ</a>
    </div>

    <div class="card">
        <h2 style="text-align: center; margin-bottom: 1.5rem;"><?php echo htmlspecialchars($lang['login_heading']); ?></h2>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label for="username"><?php echo $lang['username']; ?></label>
                <input type="text" id="username" name="username" placeholder="<?php echo htmlspecialchars($lang['username']); ?>" required autofocus>
            </div>

            <div class="form-group">
                <label for="password"><?php echo $lang['password']; ?></label>
                <input type="password" id="password" name="password" placeholder="<?php echo htmlspecialchars($lang['password']); ?>" required>
            </div>

            <button type="submit" class="btn" style="width: 100%; margin-top: 0.5rem;"><?php echo $lang['log_in']; ?></button>
        </form>
    </div>
</div>

</body>
</html>