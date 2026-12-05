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
    if (strtolower($user['accountrole']) == "player") {
        $found = 1;
    }
}
if ($found == 0) {
    header("Location: login.html");
    exit;
}

$profileMessage = "";
$profileError = 0;

if ($_FILES) {
    $firstname     = $_POST['firstname'];
    $lastname      = $_POST['lastname'];
    $skilllevel    = $_POST['skilllevel'];
    $dateofbirth   = $_POST['dateofbirth'];
    $contactnumber = $_POST['contactnumber'];
    $city          = $_POST['city'];

    $allowedSkillLevels = array('beginner', 'intermediate', 'advanced');

    $newPicturePath = "";
    $uploadMessage = "";
    if ($_FILES['avatar']['name'] != "") {
        $destination = "images/avatars/";

        $filename = $loginemail . "_" . basename($_FILES['avatar']['name']);

        $targetfilepath = $destination . $filename;

        $allowfile = array('jpeg', 'png', 'jpg', 'gif');

        $filetype = pathinfo($targetfilepath, PATHINFO_EXTENSION);

        if (in_array(strtolower($filetype), $allowfile)) {
            $finalfolder = move_uploaded_file($_FILES['avatar']['tmp_name'], $targetfilepath);
            if ($finalfolder) {
                $newPicturePath = $targetfilepath;
            } else {
                $uploadMessage = "The image could not be saved. Check that the images/avatars folder exists.";
            }
        } else {
            $uploadMessage = "Choose a JPG, JPEG, PNG, or GIF image.";
        }
    }

    if ($firstname == "" || $lastname == "") {
        $profileMessage = "Enter your first and last name.";
        $profileError = 1;
    } else if (in_array(strtolower($skilllevel), $allowedSkillLevels) == false) {
        $profileMessage = "Choose a valid skill level.";
        $profileError = 1;
    } else if ($city == "") {
        $profileMessage = "Enter your city.";
        $profileError = 1;
    } else if ($uploadMessage != "") {
        $profileMessage = $uploadMessage;
        $profileError = 1;
    } else {
        if ($dateofbirth == "") {
            $birthvalue = "NULL";
        } else {
            $birthvalue = "'$dateofbirth'";
        }

        if ($newPicturePath == "") {
            $picturevalue = "profilepicture";
        } else {
            $picturevalue = "'$newPicturePath'";
        }

        $sql = "UPDATE dbo.Users
                SET firstname = '$firstname', lastname = '$lastname', skilllevel = '$skilllevel',
                    dateofbirth = $birthvalue, contactnumber = '$contactnumber', city = '$city',
                    preferredsport = 'Pickleball', profilepicture = $picturevalue
                WHERE playeremail = '$loginemail'";
        $result = sqlsrv_query($conn, $sql);
        if ($result) {
            $profileMessage = "Your profile has been saved.";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }
}

$sqlProfile = "SELECT *, CONVERT(VARCHAR(10), dateofbirth, 23) AS birthtext FROM dbo.Users WHERE playeremail = '$loginemail'";
$ansProfile = sqlsrv_query($conn, $sqlProfile);
$profile = sqlsrv_fetch_array($ansProfile);

$firstname      = $profile['firstname'];
$lastname       = $profile['lastname'];
$skilllevel     = strtolower($profile['skilllevel']);
$dateofbirth    = $profile['birthtext'];
$contactnumber  = $profile['contactnumber'];
$city           = $profile['city'];
$profilepicture = $profile['profilepicture'];
$preferredsport = $profile['preferredsport'];
if ($preferredsport == null || $preferredsport == "") {
    $preferredsport = "Pickleball";
}

$sqlToday = "SELECT CONVERT(VARCHAR(10), GETDATE(), 23) AS TODAY, CONVERT(VARCHAR(5), GETDATE(), 108) AS NOWTIME";
$ansToday = sqlsrv_query($conn, $sqlToday);
$TodayArray = sqlsrv_fetch_array($ansToday);
$today = $TodayArray['TODAY'];
$nowtime = $TodayArray['NOWTIME'];

$sql1 = "SELECT *,
                CONVERT(VARCHAR(10), BookingDate, 23) AS PlayDate,
                CONVERT(VARCHAR(5), StartTime, 108) AS PlayTime,
                CONVERT(VARCHAR(19), CreatedAt, 120) AS CreatedAtText
         FROM dbo.CourtBookings
         WHERE PlayerEmail = '$loginemail' AND BookingStatus = 'Confirmed'
           AND (BookingDate > '$today' OR (BookingDate = '$today' AND StartTime >= '$nowtime'))
         ORDER BY BookingDate, StartTime";
$result1 = sqlsrv_query($conn, $sql1);

$sql2 = "SELECT SessionID, PlaceName,
                CONVERT(VARCHAR(10), BookingDate, 23) AS PlayDate,
                CONVERT(VARCHAR(5), StartTime, 108) AS PlayTime,
                Fee, BookingStatus,
                COUNT(OpenPlayBookingID) AS SlotsReserved,
                CONVERT(VARCHAR(19), MIN(CreatedAt), 120) AS CreatedAtText
         FROM dbo.OpenPlayBookings
         WHERE PlayerEmail = '$loginemail' AND BookingStatus = 'Confirmed'
           AND (BookingDate > '$today' OR (BookingDate = '$today' AND StartTime >= '$nowtime'))
         GROUP BY SessionID, PlaceName, BookingDate, StartTime, Fee, BookingStatus
         ORDER BY BookingDate, StartTime";
$result2 = sqlsrv_query($conn, $sql2);

$sql3 = "SELECT *,
                CONVERT(VARCHAR(10), BookingDate, 23) AS PlayDate,
                CONVERT(VARCHAR(5), StartTime, 108) AS PlayTime,
                CONVERT(VARCHAR(19), CreatedAt, 120) AS CreatedAtText
         FROM dbo.CourtBookings
         WHERE PlayerEmail = '$loginemail'
           AND (BookingStatus = 'Cancelled' OR BookingDate < '$today' OR (BookingDate = '$today' AND StartTime < '$nowtime'))
         ORDER BY BookingDate DESC, StartTime DESC";
$result3 = sqlsrv_query($conn, $sql3);

$sql4 = "SELECT SessionID, PlaceName,
                CONVERT(VARCHAR(10), BookingDate, 23) AS PlayDate,
                CONVERT(VARCHAR(5), StartTime, 108) AS PlayTime,
                Fee, BookingStatus,
                COUNT(OpenPlayBookingID) AS SlotsReserved,
                CONVERT(VARCHAR(19), MIN(CreatedAt), 120) AS CreatedAtText
         FROM dbo.OpenPlayBookings
         WHERE PlayerEmail = '$loginemail'
           AND (BookingStatus = 'Cancelled' OR BookingDate < '$today' OR (BookingDate = '$today' AND StartTime < '$nowtime'))
         GROUP BY SessionID, PlaceName, BookingDate, StartTime, Fee, BookingStatus
         ORDER BY BookingDate DESC, StartTime DESC";
$result4 = sqlsrv_query($conn, $sql4);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paddle Petal | Player Profile</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@500;600;700;800;900&family=Quicksand:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="forms.css">
    <link rel="stylesheet" href="profile.css">
</head>
<body>
    <header class="profile-page-header">
        <form class="link-form" action="court.php" method="POST">
            <?php echo $hidden; ?>
            <input type="hidden" name="searchcourts" value="">
            <button class="profile-brand link-button" type="submit">
                <img src="images/logo.png" alt="Paddle Petal logo">
                <strong>Paddle Petal</strong>
            </button>
        </form>

        <form class="link-form" action="court.php" method="POST">
            <?php echo $hidden; ?>
            <input type="hidden" name="searchcourts" value="">
            <button class="back-to-courts link-button" type="submit">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                Back to courts
            </button>
        </form>
    </header>

    <main class="profile-page">
        <?php if ($profileMessage != "") { ?>
            <?php if ($profileError == 1) { ?>
                <section class="alert alert-danger" role="alert"><?php echo $profileMessage; ?></section>
            <?php } else { ?>
                <section class="alert alert-success" role="status"><?php echo $profileMessage; ?></section>
            <?php } ?>
        <?php } ?>

        <header class="profile-welcome">
            <p class="profile-eyebrow">PLAYER PROFILE</p>
            <h1>Hello, <?php echo $firstname; ?>!</h1>
            <p>Your pickleball profile, bookings, and play history.</p>
        </header>

        <section class="profile-layout">
            <aside class="profile-sidebar">
                <section class="profile-summary-card">
                    <figure class="profile-avatar">
                        <?php if ($profilepicture != null && $profilepicture != "") { ?>
                            <img src="<?php echo $profilepicture; ?>" alt="Your profile photo">
                        <?php } else { ?>
                            <i class="fa-regular fa-user" aria-hidden="true"></i>
                        <?php } ?>
                    </figure>

                    <p class="profile-eyebrow">PADDLE PETAL PLAYER</p>
                    <h2><?php echo $firstname . " " . $lastname; ?></h2>
                    <p class="profile-email"><?php echo $loginemail; ?></p>

                    <a class="profile-edit-link" href="#edit-profile">
                        Edit profile
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </a>
                </section>
            </aside>

            <section class="profile-main-content">
                <section class="profile-content-card" id="upcoming-court-bookings">
                    <header class="section-heading">
                        <p class="profile-eyebrow">YOUR COURT RESERVATIONS</p>
                        <h2>Upcoming court bookings</h2>
                        <p>Your upcoming reserved court times.</p>
                    </header>

                    <?php
                    $upcomingcourts = 0;
                    while ($BOOKING = sqlsrv_fetch_array($result1)) {
                        $upcomingcourts = $upcomingcourts + 1;
                        echo '<article class="booking-card">
                                <section class="booking-card-description">
                                    <p class="booking-type">Court booking</p>
                                    <h3>' . $BOOKING['CourtName'] . '</h3>
                                    <p class="booking-location">' . $BOOKING['City'] . '</p>
                                    <p class="booking-location">Receipt ID: #' . $BOOKING['CourtBookingID'] . '</p>
                                    <p class="booking-location">Status: ' . $BOOKING['BookingStatus'] . '</p>
                                    <p class="booking-location">Created: ' . $BOOKING['CreatedAtText'] . '</p>
                                </section>

                                <section class="booking-time">
                                    <p>' . $BOOKING['PlayDate'] . '</p>
                                    <p>' . $BOOKING['PlayTime'] . '</p>
                                </section>

                                <p class="booking-price">&#8369;' . $BOOKING['HourlyRate'] . '</p>

                                <form class="cancel-booking-form" action="booking.php" method="POST" onsubmit="return confirm(\'Cancel this court booking?\');">
                                    ' . $hidden . '
                                    <input type="hidden" name="bookingtype" value="cancel_court">
                                    <input type="hidden" name="courtbookingid" value="' . $BOOKING['CourtBookingID'] . '">
                                    <button class="cancel-booking-button" type="submit">Cancel booking</button>
                                </form>
                            </article>';
                    }
                    if ($upcomingcourts == 0) {
                        echo '<section class="empty-state">
                                <strong class="empty-state-icon" aria-hidden="true"><i class="fa-regular fa-calendar"></i></strong>
                                <h3>No upcoming court bookings</h3>
                                <p>Your reserved court times will appear here.</p>
                            </section>';
                    }
                    ?>
                </section>

                <section class="profile-content-card" id="upcoming-open-play">
                    <header class="section-heading">
                        <p class="profile-eyebrow">COMMUNITY GAMES</p>
                        <h2>Upcoming open-play sessions</h2>
                        <p>Open-play sessions you have joined.</p>
                    </header>

                    <?php
                    $upcomingplays = 0;
                    while ($PLAY = sqlsrv_fetch_array($result2)) {
                        $upcomingplays = $upcomingplays + 1;
                        $sessionID = $PLAY['SessionID'];

                        $sqlPlace = "SELECT CourtName, City FROM dbo.HostOpenPlaySessions WHERE SessionID = '$sessionID'";
                        $ansPlace = sqlsrv_query($conn, $sqlPlace);
                        $PLACE = sqlsrv_fetch_array($ansPlace);
                        $location = "";
                        if ($PLACE != null) {
                            $location = $PLACE['CourtName'] . ", " . $PLACE['City'];
                        }

                        $sqlIDs = "SELECT OpenPlayBookingID FROM dbo.OpenPlayBookings
                                   WHERE SessionID = '$sessionID' AND PlayerEmail = '$loginemail' AND BookingStatus = 'Confirmed'
                                   ORDER BY OpenPlayBookingID";
                        $ansIDs = sqlsrv_query($conn, $sqlIDs);
                        $receiptIDs = "";
                        while ($RECEIPT = sqlsrv_fetch_array($ansIDs)) {
                            if ($receiptIDs == "") {
                                $receiptIDs = "#" . $RECEIPT['OpenPlayBookingID'];
                            } else {
                                $receiptIDs = $receiptIDs . ", #" . $RECEIPT['OpenPlayBookingID'];
                            }
                        }

                        $slotword = "slots";
                        if ($PLAY['SlotsReserved'] == 1) {
                            $slotword = "slot";
                        }
                        $total = $PLAY['Fee'] * $PLAY['SlotsReserved'];

                        echo '<article class="booking-card">
                                <section class="booking-card-description">
                                    <p class="booking-type">Open play</p>
                                    <h3>' . $PLAY['PlaceName'] . '</h3>
                                    <p class="booking-location">' . $location . '</p>
                                    <p class="booking-location">' . $PLAY['SlotsReserved'] . ' ' . $slotword . ' reserved</p>
                                    <p class="booking-location">Receipt IDs: ' . $receiptIDs . '</p>
                                    <p class="booking-location">Status: ' . $PLAY['BookingStatus'] . '</p>
                                    <p class="booking-location">Created: ' . $PLAY['CreatedAtText'] . '</p>
                                </section>

                                <section class="booking-time">
                                    <p>' . $PLAY['PlayDate'] . '</p>
                                    <p>' . $PLAY['PlayTime'] . '</p>
                                </section>

                                <p class="booking-price">&#8369;' . $total . '</p>

                                <form class="cancel-booking-form" action="booking.php" method="POST" onsubmit="return confirm(\'Cancel your reservation for this open-play session?\');">
                                    ' . $hidden . '
                                    <input type="hidden" name="bookingtype" value="leave_openplay">
                                    <input type="hidden" name="session_id" value="' . $sessionID . '">
                                    <button class="cancel-booking-button" type="submit">Cancel reservation</button>
                                </form>
                            </article>';
                    }
                    if ($upcomingplays == 0) {
                        echo '<section class="empty-state">
                                <strong class="empty-state-icon" aria-hidden="true"><i class="fa-regular fa-calendar"></i></strong>
                                <h3>No upcoming open-play sessions</h3>
                                <p>Sessions you join will appear here.</p>
                            </section>';
                    }
                    ?>
                </section>

                <section class="profile-content-card" id="play-history">
                    <header class="section-heading">
                        <p class="profile-eyebrow">PAST SESSIONS</p>
                        <h2>Play history and receipts</h2>
                        <p>Your completed and cancelled bookings, including their receipt details.</p>
                    </header>

                    <?php
                    $historycount = 0;

                    while ($BOOKING = sqlsrv_fetch_array($result3)) {
                        $historycount = $historycount + 1;
                        $bookingtypetext = "Court booking";
                        if ($BOOKING['BookingStatus'] == "Cancelled") {
                            $bookingtypetext = "Cancelled court booking";
                        }
                        echo '<article class="booking-card">
                                <section class="booking-card-description">
                                    <p class="booking-type">' . $bookingtypetext . '</p>
                                    <h3>' . $BOOKING['CourtName'] . '</h3>
                                    <p class="booking-location">' . $BOOKING['City'] . '</p>
                                    <p class="booking-location">Receipt IDs: #' . $BOOKING['CourtBookingID'] . '</p>
                                    <p class="booking-location">Status: ' . $BOOKING['BookingStatus'] . '</p>
                                    <p class="booking-location">Created: ' . $BOOKING['CreatedAtText'] . '</p>
                                </section>

                                <section class="booking-time">
                                    <p>' . $BOOKING['PlayDate'] . '</p>
                                    <p>' . $BOOKING['PlayTime'] . '</p>
                                </section>

                                <p class="booking-price">&#8369;' . $BOOKING['HourlyRate'] . '</p>
                            </article>';
                    }

                    while ($PLAY = sqlsrv_fetch_array($result4)) {
                        $historycount = $historycount + 1;
                        $sessionID = $PLAY['SessionID'];
                        $status = $PLAY['BookingStatus'];

                        $sqlPlace = "SELECT CourtName, City FROM dbo.HostOpenPlaySessions WHERE SessionID = '$sessionID'";
                        $ansPlace = sqlsrv_query($conn, $sqlPlace);
                        $PLACE = sqlsrv_fetch_array($ansPlace);
                        $location = "";
                        if ($PLACE != null) {
                            $location = $PLACE['CourtName'] . ", " . $PLACE['City'];
                        }

                        $sqlIDs = "SELECT OpenPlayBookingID FROM dbo.OpenPlayBookings
                                   WHERE SessionID = '$sessionID' AND PlayerEmail = '$loginemail' AND BookingStatus = '$status'
                                   ORDER BY OpenPlayBookingID";
                        $ansIDs = sqlsrv_query($conn, $sqlIDs);
                        $receiptIDs = "";
                        while ($RECEIPT = sqlsrv_fetch_array($ansIDs)) {
                            if ($receiptIDs == "") {
                                $receiptIDs = "#" . $RECEIPT['OpenPlayBookingID'];
                            } else {
                                $receiptIDs = $receiptIDs . ", #" . $RECEIPT['OpenPlayBookingID'];
                            }
                        }

                        $bookingtypetext = "Open play";
                        if ($status == "Cancelled") {
                            $bookingtypetext = "Cancelled open-play session";
                        }
                        $slotsline = "";
                        if ($PLAY['SlotsReserved'] > 1) {
                            $slotsline = '<p class="booking-location">' . $PLAY['SlotsReserved'] . ' slots reserved</p>';
                        }
                        $total = $PLAY['Fee'] * $PLAY['SlotsReserved'];

                        echo '<article class="booking-card">
                                <section class="booking-card-description">
                                    <p class="booking-type">' . $bookingtypetext . '</p>
                                    <h3>' . $PLAY['PlaceName'] . '</h3>
                                    <p class="booking-location">' . $location . '</p>
                                    ' . $slotsline . '
                                    <p class="booking-location">Receipt IDs: ' . $receiptIDs . '</p>
                                    <p class="booking-location">Status: ' . $status . '</p>
                                    <p class="booking-location">Created: ' . $PLAY['CreatedAtText'] . '</p>
                                </section>

                                <section class="booking-time">
                                    <p>' . $PLAY['PlayDate'] . '</p>
                                    <p>' . $PLAY['PlayTime'] . '</p>
                                </section>

                                <p class="booking-price">&#8369;' . $total . '</p>
                            </article>';
                    }

                    if ($historycount == 0) {
                        echo '<section class="empty-state">
                                <strong class="empty-state-icon" aria-hidden="true"><i class="fa-solid fa-clock-rotate-left"></i></strong>
                                <h3>No play history yet</h3>
                                <p>Past or cancelled activity will appear here.</p>
                            </section>';
                    }
                    ?>
                </section>

                <section class="profile-content-card" id="edit-profile">
                    <header class="section-heading">
                        <p class="profile-eyebrow">YOUR ACCOUNT</p>
                        <h2>Edit profile</h2>
                        <p>Update your name, profile picture, and player information.</p>
                    </header>

                    <form class="profile-edit-form" action="profile.php#edit-profile" method="POST" enctype="multipart/form-data">
                        <?php echo $hidden; ?>
                        <label for="firstname">
                            First name
                            <input id="firstname" name="firstname" type="text" value="<?php echo $firstname; ?>" required>
                        </label>

                        <label for="lastname">
                            Last name
                            <input id="lastname" name="lastname" type="text" value="<?php echo $lastname; ?>" required>
                        </label>

                        <label for="playeremail">
                            Email
                            <input id="playeremail" type="email" value="<?php echo $loginemail; ?>" readonly>
                        </label>

                        <label for="contactnumber">
                            Contact number
                            <input id="contactnumber" name="contactnumber" type="tel" value="<?php echo $contactnumber; ?>">
                        </label>

                        <label for="dateofbirth">
                            Date of birth
                            <input id="dateofbirth" name="dateofbirth" type="date" value="<?php echo $dateofbirth; ?>">
                        </label>

                        <label for="city">
                            City
                            <input id="city" name="city" type="text" value="<?php echo $city; ?>" required>
                        </label>

                        <label for="preferredsport">
                            Preferred sport
                            <input id="preferredsport" type="text" value="<?php echo $preferredsport; ?>" readonly>
                        </label>

                        <label for="skilllevel">
                            Pickleball skill level
                            <select id="skilllevel" name="skilllevel" required>
                                <option value="beginner" <?php if ($skilllevel == "beginner") { echo "selected"; } ?>>Beginner</option>
                                <option value="intermediate" <?php if ($skilllevel == "intermediate") { echo "selected"; } ?>>Intermediate</option>
                                <option value="advanced" <?php if ($skilllevel == "advanced") { echo "selected"; } ?>>Advanced</option>
                            </select>
                        </label>

                        <label class="profile-field-wide" for="avatar">
                            Profile picture
                            <input id="avatar" name="avatar" type="file" accept=".jpg,.jpeg,.png,.gif">
                            <small>Choose a JPG, JPEG, PNG, or GIF image.</small>
                        </label>

                        <button class="profile-save-button profile-field-wide" type="submit" name="saveprofile" value="1">
                            Save profile
                            <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                        </button>
                    </form>
                </section>
            </section>
        </section>
    </main>
</body>
</html>
