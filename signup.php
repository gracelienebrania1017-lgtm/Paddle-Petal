<?php
session_start();

/* Displays registration errors and success messages in a popup. */
function showRegistrationPopup($title, $message, $link, $linkText, $alertType)
{
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, "UTF-8");
    $safeMessage = htmlspecialchars($message, ENT_QUOTES, "UTF-8");
    $safeLink = htmlspecialchars($link, ENT_QUOTES, "UTF-8");
    $safeLinkText = htmlspecialchars($linkText, ENT_QUOTES, "UTF-8");

    echo "<!DOCTYPE html>";
    echo "<html lang='en'>";
    echo "<head>";
    echo "<meta charset='UTF-8'>";
    echo "<meta name='viewport' content='width=device-width, initial-scale=1.0'>";
    echo "<title>" . $safeTitle . " | Paddle Petal</title>";

    echo "<link rel='preconnect' href='https://fonts.googleapis.com'>";
    echo "<link rel='preconnect' href='https://fonts.gstatic.com' crossorigin>";
    echo "<link href='https://fonts.googleapis.com/css2?family=Quicksand:wght@400;500;600;700&family=Nunito:wght@700;800;900&display=swap' rel='stylesheet'>";

    echo "<link href='https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css' rel='stylesheet' crossorigin='anonymous'>";

    echo "<style>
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
    </style>";

    echo "</head>";
    echo "<body>";
    echo "<main>";
    echo "<dialog class='signup-popup' id='signup-popup' aria-labelledby='popup-title'>";
    echo "<section class='alert alert-" . $alertType . "' role='alert'>";
    echo "<h1 id='popup-title'>" . $safeTitle . "</h1>";
    echo "<p>" . $safeMessage . "</p>";
    echo "<nav class='signup-popup-actions' aria-label='Registration options'>";
    echo "<a class='btn btn-primary' href='" . $safeLink . "'>" . $safeLinkText . "</a>";
    echo "<form method='dialog'>";
    echo "<button class='btn btn-outline-secondary' type='submit'>Close</button>";
    echo "</form>";
    echo "</nav>";
    echo "</section>";
    echo "</dialog>";
    echo "</main>";

    echo "<script>
        var registrationPopup = document.getElementById('signup-popup');

        if (registrationPopup && typeof registrationPopup.showModal === 'function') {
            registrationPopup.showModal();
        } else if (registrationPopup) {
            registrationPopup.setAttribute('open', '');
        }
    </script>";

    echo "</body>";
    echo "</html>";

    exit;
}

// Escapes text before it is placed inside a SQL Server string literal.
function signupSqlText($value)
{
    $value = str_replace("\0", "", (string)$value);
    return "N'" . str_replace("'", "''", $value) . "'";
}

/* Sends direct visits back to the account-choice page. */
if ($_SERVER['REQUEST_METHOD'] !== "POST") {
    header("Location: signup.html");
    exit;
}

/* Read the fields shared by player and host signup forms. */
$firstname = trim($_POST['firstname'] ?? "");
$lastname = trim($_POST['lastname'] ?? "");
$accountrole = strtolower(trim($_POST['accountrole'] ?? ""));
$skilllevel = trim($_POST['skilllevel'] ?? "");
$dateofbirth = trim($_POST['dateofbirth'] ?? "");
$contactnumber = trim($_POST['contactnumber'] ?? "");
$playeremail = trim($_POST['playeremail'] ?? "");
$city = trim($_POST['city'] ?? "");
$playerpassword = $_POST['playerpassword'] ?? "";
$confirmpassword = $_POST['confirmpassword'] ?? "";

/* Select the correct retry page for the chosen signup form. */
$signupFormLink = "signup.html";

if ($accountrole === "player") {
    $signupFormLink = "signup-player.html";
} elseif ($accountrole === "host") {
    $signupFormLink = "signup-host.html";
} else {
    showRegistrationPopup(
        "Choose an account type",
        "Return to signup and choose Player or Host.",
        "signup.html",
        "Choose account type",
        "danger"
    );
}

/* Check required account information. */
if (
    $firstname === "" ||
    $lastname === "" ||
    $skilllevel === "" ||
    $playeremail === "" ||
    $city === "" ||
    $playerpassword === ""
) {
    showRegistrationPopup(
        "Registration details needed",
        "Complete all required account fields and try again.",
        $signupFormLink,
        "Try again",
        "danger"
    );
}

/* Check the password confirmation. */
if ($playerpassword !== $confirmpassword) {
    showRegistrationPopup(
        "Registration failed",
        "Your passwords do not match.",
        $signupFormLink,
        "Try again",
        "danger"
    );
}

/* Connect to the existing Paddle Petal database. */
$serverName = "BRANIA\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "PADDLE PETAL",
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);

if ($conn === false) {
    showRegistrationPopup(
        "Registration failed",
        "The database connection failed. Please try again.",
        $signupFormLink,
        "Try again",
        "danger"
    );
}

/* Check whether this email already exists in Users. */
$checkSQL = "SELECT TOP 1 playeremail
             FROM dbo.Users
             WHERE LOWER(LTRIM(RTRIM(playeremail))) = LOWER(LTRIM(RTRIM(" . signupSqlText($playeremail) . ")))";

$checkResult = sqlsrv_query($conn, $checkSQL);

if ($checkResult === false) {
    die(print_r(sqlsrv_errors(), true));
}

/*
 * SQLSRV returns an array when a matching user is found,
 * null when there are no matching rows, and false on a fetch error.
 */
$existingUser = sqlsrv_fetch_array($checkResult, SQLSRV_FETCH_ASSOC);

if ($existingUser === false) {
    die(print_r(sqlsrv_errors(), true));
}

if (is_array($existingUser)) {
    showRegistrationPopup(
        "Registration failed",
        "This email is already registered.",
        $signupFormLink,
        "Try again",
        "danger"
    );
}

/* Begin a transaction to save the new account. */
if (sqlsrv_begin_transaction($conn) === false) {
    showRegistrationPopup(
        "Registration failed",
        "The account could not be saved. Please try again.",
        $signupFormLink,
        "Try again",
        "danger"
    );
}

/* Insert the user account; hosts add court listings from the dashboard. */
if ($dateofbirth === "") {
    $dateSQLValue = "NULL";
} else {
    $dateSQLValue = signupSqlText($dateofbirth);
}

$sql = "INSERT INTO dbo.Users
        (firstname, lastname, accountrole, skilllevel, dateofbirth,
         contactnumber, playeremail, city, playerpassword,
         profilepicture, preferredsport)
        VALUES (
            " . signupSqlText($firstname) . ",
            " . signupSqlText($lastname) . ",
            " . signupSqlText($accountrole) . ",
            " . signupSqlText($skilllevel) . ",
            " . $dateSQLValue . ",
            " . signupSqlText($contactnumber) . ",
            " . signupSqlText($playeremail) . ",
            " . signupSqlText($city) . ",
            " . signupSqlText($playerpassword) . ",
            NULL,
            " . signupSqlText("Pickleball") . "
        )";

$result = sqlsrv_query($conn, $sql);

if ($result === false) {
    sqlsrv_rollback($conn);

    showRegistrationPopup(
        "Registration failed",
        "Your account could not be saved. Please check your details and try again.",
        $signupFormLink,
        "Try again",
        "danger"
    );
}

/* Commit the account record. */
if (sqlsrv_commit($conn) === false) {
    sqlsrv_rollback($conn);

    showRegistrationPopup(
        "Registration failed",
        "Your account could not be completed. Please try again.",
        $signupFormLink,
        "Try again",
        "danger"
    );
}

/* Hosts log in and create their court from the dashboard after signup. */
if ($accountrole === "host") {
    showRegistrationPopup(
        "Host account created",
        "Your host account is ready. Log in as Host, then create your court from the host dashboard.",
        "login.html",
        "Go to log in",
        "success"
    );
}

/* Start player accounts at the court listings. */
$_SESSION['accountrole'] = $accountrole;
$_SESSION['firstname'] = $firstname;
$_SESSION['lastname'] = $lastname;
$_SESSION['playeremail'] = $playeremail;
$_SESSION['skilllevel'] = $skilllevel;
$_SESSION['dateofbirth'] = $dateofbirth;
$_SESSION['contactnumber'] = $contactnumber;
$_SESSION['city'] = $city;
$_SESSION['profilepicture'] = "";
$_SESSION['preferredsport'] = "Pickleball";

header("Location: court.php");
exit;
?>