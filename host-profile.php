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

$loginemail = "";
$loginpassword = "";
if ($_POST) {
    $loginemail    = $_POST['loginemail'];
    $loginpassword = $_POST['loginpassword'];
}

$hidden = '<input type="hidden" name="loginemail" value="' . $loginemail . '">
           <input type="hidden" name="loginpassword" value="' . $loginpassword . '">';

$sqlLogin = "SELECT * FROM dbo.Users WHERE playeremail = '$loginemail' AND playerpassword = '$loginpassword'";
$ansLogin = sqlsrv_query($conn, $sqlLogin);
$user = sqlsrv_fetch_array($ansLogin);

$found = 0;
if ($user != null) {
    if (strtolower($user['accountrole']) == "host") {
        $found = 1;
    }
}
if ($found == 0) {
    header("Location: login.html");
    exit;
}

$pageMessage = "";
$pageHasError = 0;

if ($_FILES) {
    $firstName     = $_POST['firstname'];
    $lastName      = $_POST['lastname'];
    $birthDate     = $_POST['dateofbirth'];
    $contactNumber = $_POST['contactnumber'];
    $city          = $_POST['city'];

    $newPicturePath = "";
    $uploadMessage = "";
    if ($_FILES['avatar']['name'] != "") {
        $destination = "images/avatars/";

        $filename = $loginemail . "_" . basename($_FILES['avatar']['name']);

        $targetfilepath = $destination . $filename;

        $allowfile = array('jpeg', 'png', 'jpg', 'gif', 'webp');

        $filetype = pathinfo($targetfilepath, PATHINFO_EXTENSION);

        if (in_array(strtolower($filetype), $allowfile)) {
            $finalfolder = move_uploaded_file($_FILES['avatar']['tmp_name'], $targetfilepath);
            if ($finalfolder) {
                $newPicturePath = $targetfilepath;
            } else {
                $uploadMessage = "The avatar could not be saved. Check that the images/avatars folder exists.";
            }
        } else {
            $uploadMessage = "Choose a JPG, PNG, GIF, or WebP image.";
        }
    }

    if ($firstName == "" || $lastName == "" || $city == "") {
        $pageMessage = "Enter your first name, last name, and city.";
        $pageHasError = 1;
    } else if ($uploadMessage != "") {
        $pageMessage = $uploadMessage;
        $pageHasError = 1;
    } else {
        if ($birthDate == "") {
            $birthvalue = "NULL";
        } else {
            $birthvalue = "'$birthDate'";
        }
        if ($contactNumber == "") {
            $contactvalue = "NULL";
        } else {
            $contactvalue = "'$contactNumber'";
        }

        if ($newPicturePath == "") {
            $picturevalue = "profilepicture";
        } else {
            $picturevalue = "'$newPicturePath'";
        }

        $sql = "UPDATE dbo.Users
                SET firstname = '$firstName', lastname = '$lastName', dateofbirth = $birthvalue,
                    contactnumber = $contactvalue, city = '$city', profilepicture = $picturevalue
                WHERE playeremail = '$loginemail' AND accountrole = 'host'";
        $result = sqlsrv_query($conn, $sql);
        if ($result) {
            $pageMessage = "Your profile has been saved.";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }
}

$sqlProfile = "SELECT *, CONVERT(VARCHAR(10), dateofbirth, 23) AS birthtext FROM dbo.Users WHERE playeremail = '$loginemail'";
$ansProfile = sqlsrv_query($conn, $sqlProfile);
$profile = sqlsrv_fetch_array($ansProfile);

$firstName      = $profile['firstname'];
$lastName       = $profile['lastname'];
$birthDate      = $profile['birthtext'];
$contactNumber  = $profile['contactnumber'];
$city           = $profile['city'];
$profilePicture = $profile['profilepicture'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paddle Petal | Host Profile</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@500;600;700;800;900&family=Quicksand:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="forms.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            color: #102d55;
            background: #f5f9ff;
            font-family: "Quicksand", sans-serif;
        }

        .profile-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            min-height: 78px;
            padding: 12px 4%;
            border-bottom: 1px solid #e3ecf8;
            background: #ffffff;
        }

        .profile-brand {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            color: #1479d2;
            font-family: "Nunito", sans-serif;
            font-size: 1.2rem;
            font-weight: 900;
            text-decoration: none;
            text-transform: uppercase;
        }

        .profile-brand img {
            width: 40px;
            height: 40px;
            object-fit: contain;
        }

        .profile-links {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .profile-links a {
            color: #1479d2;
            font-weight: 700;
            text-decoration: none;
        }

        .profile-main {
            width: min(900px, 92%);
            margin: 42px auto;
        }

        .profile-panel {
            padding: 30px;
            border: 1px solid #dce7f3;
            border-radius: 20px;
            background: #ffffff;
            box-shadow: 0 8px 24px rgba(16, 45, 85, 0.06);
        }

        .profile-eyebrow {
            margin: 0 0 7px;
            color: #1479d2;
            font-size: 0.78rem;
            font-weight: 800;
            letter-spacing: 0.15em;
            text-transform: uppercase;
        }

        h1 {
            color: #102d55;
            font-family: "Nunito", sans-serif;
            font-weight: 900;
        }

        .profile-description {
            color: #71839d;
        }

        .avatar-preview {
            display: block;
            width: 96px;
            height: 96px;
            margin: 18px 0;
            border: 3px solid #e3ecf8;
            border-radius: 50%;
            background: #e8f3ff;
            object-fit: cover;
        }

        .profile-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .profile-form label {
            display: grid;
            gap: 7px;
            color: #284567;
            font-weight: 700;
        }

        .profile-form input {
            width: 100%;
            min-height: 48px;
            padding: 10px 14px;
            border: 1px solid #cbdcf2;
            border-radius: 12px;
            color: #102d55;
            background: #ffffff;
            font: inherit;
        }

        .profile-form input:focus {
            border-color: #1479d2;
            outline: 3px solid rgba(20, 121, 210, 0.13);
        }

        .profile-wide {
            grid-column: 1 / -1;
        }

        .profile-save {
            min-height: 50px;
            border: 0;
            border-radius: 999px;
            color: #ffffff;
            background: #1479d2;
            font: inherit;
            font-weight: 800;
            cursor: pointer;
        }

        .profile-save:hover {
            background: #0e68bb;
        }

        .profile-message {
            margin: 18px 0;
            padding: 13px 16px;
            border-radius: 12px;
        }

        .profile-message.success {
            color: #155724;
            background: #dff3e5;
        }

        .profile-message.error {
            color: #842029;
            background: #f8d7da;
        }

        @media (max-width: 600px) {
            .profile-header {
                padding: 10px 4%;
            }

            .profile-brand {
                font-size: 0.95rem;
            }

            .profile-brand img {
                width: 34px;
                height: 34px;
            }

            .profile-panel {
                padding: 20px;
            }

            .profile-form {
                grid-template-columns: 1fr;
            }

            .profile-wide {
                grid-column: auto;
            }
        }
    </style>
</head>
<body>
    <header class="profile-header">
        <form class="link-form" action="manager.php" method="POST">
            <?php echo $hidden; ?>
            <input type="hidden" name="manager_action" value="">
            <button class="profile-brand link-button" type="submit">
                <img src="images/logo.png" alt="Paddle Petal logo">
                <strong>Paddle Petal</strong>
            </button>
        </form>

        <nav class="profile-links" aria-label="Host profile navigation">
            <form class="link-form" action="manager.php" method="POST">
                <?php echo $hidden; ?>
                <input type="hidden" name="manager_action" value="">
                <button class="link-button" type="submit" style="color: #1479d2; font-weight: 700;">Back to dashboard</button>
            </form>
            <a href="logout.php">Log out</a>
        </nav>
    </header>

    <main class="profile-main">
        <section class="profile-panel">
            <p class="profile-eyebrow">Host account</p>
            <h1>Edit profile</h1>
            <p class="profile-description">
                Update your host contact details and profile photo.
            </p>

            <?php if ($pageMessage != "") { ?>
                <?php if ($pageHasError == 1) { ?>
                    <div class="profile-message error" role="status"><?php echo $pageMessage; ?></div>
                <?php } else { ?>
                    <div class="profile-message success" role="status"><?php echo $pageMessage; ?></div>
                <?php } ?>
            <?php } ?>

            <?php if ($profilePicture != null && $profilePicture != "") { ?>
                <img class="avatar-preview" src="<?php echo $profilePicture; ?>" alt="Your profile photo">
            <?php } else { ?>
                <div class="avatar-preview" aria-label="No profile photo yet"></div>
            <?php } ?>

            <form class="profile-form" action="host-profile.php" method="POST" enctype="multipart/form-data">
                <?php echo $hidden; ?>
                <label>
                    First name
                    <input type="text" name="firstname" maxlength="50" value="<?php echo $firstName; ?>" required>
                </label>

                <label>
                    Last name
                    <input type="text" name="lastname" maxlength="50" value="<?php echo $lastName; ?>" required>
                </label>

                <label>
                    Email
                    <input type="email" value="<?php echo $loginemail; ?>" readonly>
                </label>

                <label>
                    Contact number
                    <input type="tel" name="contactnumber" maxlength="30" value="<?php echo $contactNumber; ?>">
                </label>

                <label>
                    Date of birth
                    <input type="date" name="dateofbirth" value="<?php echo $birthDate; ?>">
                </label>

                <label>
                    City
                    <input type="text" name="city" maxlength="100" value="<?php echo $city; ?>" required>
                </label>

                <label class="profile-wide">
                    Profile picture
                    <input type="file" name="avatar" accept=".jpg,.jpeg,.png,.gif,.webp">
                </label>

                <button class="profile-save profile-wide" type="submit" name="saveprofile" value="1">
                    Save profile
                </button>
            </form>
        </section>
    </main>
</body>
</html>
