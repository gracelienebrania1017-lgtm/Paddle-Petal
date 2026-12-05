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

$firstname       = $_POST['firstname'];
$lastname        = $_POST['lastname'];
$accountrole     = $_POST['accountrole'];
$skilllevel      = $_POST['skilllevel'];
$dateofbirth     = $_POST['dateofbirth'];
$contactnumber   = $_POST['contactnumber'];
$playeremail     = $_POST['playeremail'];
$city            = $_POST['city'];
$playerpassword  = $_POST['playerpassword'];
$confirmpassword = $_POST['confirmpassword'];

$signupFormLink = "signup.html";
if ($accountrole == "player") {
    $signupFormLink = "signup-player.html";
} else if ($accountrole == "host") {
    $signupFormLink = "signup-host.html";
}

$sql1 = "SELECT COUNT(playeremail) AS emailcount FROM dbo.Users WHERE playeremail = '$playeremail'";
$result1 = sqlsrv_query($conn, $sql1);
$EmailArray = sqlsrv_fetch_array($result1);
$emailcount = $EmailArray['emailcount'];

$success = 0;
$alertType = "danger";
if ($accountrole != "player" && $accountrole != "host") {
    $title = "Choose an account type";
    $message = "Return to signup and choose Player or Host.";
} else if ($playerpassword != $confirmpassword) {
    $title = "Registration failed";
    $message = "Your passwords do not match.";
} else if ($emailcount > 0) {
    $title = "Registration failed";
    $message = "This email is already registered.";
} else {
    if ($dateofbirth == "") {
        $birthvalue = "NULL";
    } else {
        $birthvalue = "'$dateofbirth'";
    }

    $sql = "INSERT INTO dbo.Users
            (firstname, lastname, accountrole, skilllevel, dateofbirth,
             contactnumber, playeremail, city, playerpassword,
             profilepicture, preferredsport)
            VALUES ('$firstname', '$lastname', '$accountrole', '$skilllevel', $birthvalue,
                    '$contactnumber', '$playeremail', '$city', '$playerpassword',
                    NULL, 'Pickleball')";
    $result = sqlsrv_query($conn, $sql);

    if ($result) {
        $success = 1;
        $alertType = "success";
        if ($accountrole == "host") {
            $title = "Host account created";
            $message = "Your host account is ready. Log in as Host, then create your court from the host dashboard.";
        } else {
            $title = "Player account created";
            $message = "Welcome to Paddle Petal, " . $firstname . "! Your account is ready.";
        }
    } else {
        die(print_r(sqlsrv_errors(), true));
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?> | Paddle Petal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@400;500;600;700&family=Nunito:wght@700;800;900&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <style>
        body {
            min-height: 100vh;
            margin: 0;
            display: grid;
            place-items: center;
            color: #102d55;
            background-color: #f5f9ff;
            font-family: 'Quicksand', sans-serif;
        }

        .signup-popup {
            width: min(92%, 520px);
            padding: 0;
            border: 0;
            border-radius: 18px;
            background-color: transparent;
        }

        .signup-popup::backdrop {
            background-color: rgba(16, 45, 85, 0.55);
        }

        .signup-popup .alert {
            margin: 0;
            padding: 28px;
            border-radius: 18px;
            box-shadow: 0 14px 38px rgba(16, 45, 85, 0.18);
        }

        .signup-popup h1 {
            margin: 0 0 10px;
            color: #102d55;
            font-family: 'Nunito', sans-serif;
            font-size: 1.8rem;
            font-weight: 900;
        }

        .signup-popup p {
            margin: 0 0 20px;
            font-size: 1.05rem;
        }

        .signup-popup-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .signup-popup .btn-primary {
            border-color: #1479d2;
            background-color: #1479d2;
        }

        .signup-popup .btn-primary:hover {
            border-color: #102d55;
            background-color: #102d55;
        }
    </style>
</head>
<body>
    <main>
        <dialog class="signup-popup" id="signup-popup" aria-labelledby="popup-title">
            <section class="alert alert-<?php echo $alertType; ?>" role="alert">
                <h1 id="popup-title"><?php echo $title; ?></h1>
                <p><?php echo $message; ?></p>

                <nav class="signup-popup-actions" aria-label="Registration options">
                    <?php if ($success == 1 && $accountrole == "player") { ?>
                        <form action="court.php" method="POST">
                            <input type="hidden" name="loginemail" value="<?php echo $playeremail; ?>">
                            <input type="hidden" name="loginpassword" value="<?php echo $playerpassword; ?>">
                            <input type="hidden" name="searchcourts" value="">
                            <button class="btn btn-primary" type="submit">Find a court</button>
                        </form>
                    <?php } else if ($success == 1) { ?>
                        <a class="btn btn-primary" href="login.html">Go to log in</a>
                    <?php } else { ?>
                        <a class="btn btn-primary" href="<?php echo $signupFormLink; ?>">Try again</a>
                    <?php } ?>
                    <form method="dialog">
                        <button class="btn btn-outline-secondary" type="submit">Close</button>
                    </form>
                </nav>
            </section>
        </dialog>
    </main>

    <script>
        var registrationPopup = document.getElementById('signup-popup');

        if (registrationPopup && typeof registrationPopup.showModal === 'function') {
            registrationPopup.showModal();
        } else if (registrationPopup) {
            registrationPopup.setAttribute('open', '');
        }
    </script>
</body>
</html>
