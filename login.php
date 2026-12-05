<?php
$serverName = "BRANIA\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "PADDLE PETAL",
    "UID" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);
if ($conn == false) {
    die(print_r(sqlsrv_errors(), true));
}

$accountrole   = $_POST['accountrole'];
$loginemail    = $_POST['loginemail'];
$loginpassword = $_POST['loginpassword'];

$sql = "SELECT * FROM dbo.Users
        WHERE playeremail = '$loginemail'
          AND playerpassword = '$loginpassword'
          AND accountrole = '$accountrole'";
$result = sqlsrv_query($conn, $sql);
if ($result == false) {
    die(print_r(sqlsrv_errors(), true));
}
$user = sqlsrv_fetch_array($result);

if ($user == null) {
    header("Location: login.html?login=failed");
    exit;
}

$nextpage = "court.php";
if (strtolower($user['accountrole']) == "host") {
    $nextpage = "manager.php";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Logging in | Paddle Petal</title>
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@400;500;600;700&family=Nunito:wght@700;800;900&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <style>
        body { min-height: 100vh; margin: 0; display: grid; place-items: center; color: #102d55; background-color: #f5f9ff; font-family: 'Quicksand', sans-serif; }
        .login-done { width: min(92%, 460px); padding: 28px; border-radius: 18px; background: #ffffff; box-shadow: 0 14px 38px rgba(16, 45, 85, 0.12); text-align: center; }
        .login-done h1 { font-family: 'Nunito', sans-serif; font-weight: 900; font-size: 1.6rem; }
        .login-done .btn-primary { border-color: #1479d2; background-color: #1479d2; }
    </style>
</head>
<body>
    <main class="login-done">
        <h1>Welcome, <?php echo $user['firstname']; ?>!</h1>
        <p>Opening your account...</p>

        <form id="continue-form" action="<?php echo $nextpage; ?>" method="POST">
            <input type="hidden" name="loginemail" value="<?php echo $loginemail; ?>">
            <input type="hidden" name="loginpassword" value="<?php echo $loginpassword; ?>">
            <input type="hidden" name="searchcourts" value="">
            <input type="hidden" name="manager_action" value="">
            <button class="btn btn-primary" type="submit">Continue</button>
        </form>
    </main>

    <script>
        document.getElementById("continue-form").submit();
    </script>
</body>
</html>
