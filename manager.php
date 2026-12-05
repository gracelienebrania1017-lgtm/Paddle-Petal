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
$managerAction = "";
if ($_POST) {
    $loginemail    = $_POST['loginemail'];
    $loginpassword = $_POST['loginpassword'];
    $managerAction = $_POST['manager_action'];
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

$hostEmail = $loginemail;
$hostFirstName = $user['firstname'];
$hostName = $user['firstname'] . " " . $user['lastname'];
$hostPicture = $user['profilepicture'];

$managerMessage = "";
$managerError = 0;

if ($managerAction == "create_court") {
    $courtName   = $_POST['courtname'];
    $city        = $_POST['city'];
    $price       = $_POST['price'];
    $openingTime = $_POST['opening_time'];
    $closingTime = $_POST['closing_time'];

    $sql1 = "SELECT COUNT(courtname) AS same FROM dbo.Courts WHERE courtname = '$courtName' AND city = '$city'";
    $ans1 = sqlsrv_query($conn, $sql1);
    $SameArray = sqlsrv_fetch_array($ans1);
    $same = $SameArray['same'];

    $destination = "images/courts/";

    $filename = "court_" . basename($_FILES['court_image']['name']);

    $targetfilepath = $destination . $filename;

    $allowfile = array('jpeg', 'png', 'jpg', 'gif', 'webp');

    $filetype = pathinfo($targetfilepath, PATHINFO_EXTENSION);

    if ($courtName == "" || $city == "" || $price == "") {
        $managerMessage = "Enter the court name, city, and a valid rate.";
        $managerError = 1;
    } else if ($price < 0) {
        $managerMessage = "The hourly rate must be zero or more.";
        $managerError = 1;
    } else if ($openingTime == "" || $closingTime == "" || $closingTime <= $openingTime) {
        $managerMessage = "Enter valid operating hours. Closing time must be after opening time.";
        $managerError = 1;
    } else if ($same > 0) {
        $managerMessage = "The court could not be created. A court with this name already exists in this city.";
        $managerError = 1;
    } else if ($_FILES['court_image']['name'] == "") {
        $managerMessage = "Choose a court image to upload.";
        $managerError = 1;
    } else if (in_array(strtolower($filetype), $allowfile) == false) {
        $managerMessage = "Upload a JPG, PNG, GIF, or WebP image.";
        $managerError = 1;
    } else {
        $finalfolder = move_uploaded_file($_FILES['court_image']['tmp_name'], $targetfilepath);
        if ($finalfolder) {
            $sql = "INSERT INTO dbo.Courts
                    (courtname, city, price, guest_capacity, image_path, availability, HostEmail, opening_time, closing_time)
                    VALUES ('$courtName', '$city', '$price', 1, '$targetfilepath', 'Available', '$hostEmail', '$openingTime', '$closingTime')";
            $result = sqlsrv_query($conn, $sql);
            if ($result) {
                $managerMessage = "The court and its image were added.";
            } else {
                die(print_r(sqlsrv_errors(), true));
            }
        } else {
            $managerMessage = "The image could not be saved. Check that the images/courts folder exists.";
            $managerError = 1;
        }
    }
}

else if ($managerAction == "update_court") {
    $courtName    = $_POST['courtname'];
    $city         = $_POST['city'];
    $price        = $_POST['price'];
    $openingTime  = $_POST['opening_time'];
    $closingTime  = $_POST['closing_time'];
    $availability = $_POST['availability'];

    $statuses = array('Available', 'Unavailable');

    $newImagePath = "";
    $uploadMessage = "";
    if ($_FILES['court_image']['name'] != "") {
        $destination = "images/courts/";

        $filename = "court_" . basename($_FILES['court_image']['name']);

        $targetfilepath = $destination . $filename;

        $allowfile = array('jpeg', 'png', 'jpg', 'gif', 'webp');

        $filetype = pathinfo($targetfilepath, PATHINFO_EXTENSION);

        if (in_array(strtolower($filetype), $allowfile)) {
            $finalfolder = move_uploaded_file($_FILES['court_image']['tmp_name'], $targetfilepath);
            if ($finalfolder) {
                $newImagePath = $targetfilepath;
            } else {
                $uploadMessage = "The image could not be saved. Check that the images/courts folder exists.";
            }
        } else {
            $uploadMessage = "Upload a JPG, PNG, GIF, or WebP image.";
        }
    }

    if ($price == "" || $price < 0) {
        $managerMessage = "Enter a valid price.";
        $managerError = 1;
    } else if (in_array($availability, $statuses) == false) {
        $managerMessage = "Choose a valid court status.";
        $managerError = 1;
    } else if ($openingTime == "" || $closingTime == "" || $closingTime <= $openingTime) {
        $managerMessage = "Enter valid operating hours. Closing time must be after opening time.";
        $managerError = 1;
    } else if ($uploadMessage != "") {
        $managerMessage = $uploadMessage;
        $managerError = 1;
    } else {
        if ($newImagePath == "") {
            $imagevalue = "image_path";
        } else {
            $imagevalue = "'$newImagePath'";
        }

        $sql = "UPDATE dbo.Courts
                SET price = '$price', guest_capacity = 1, image_path = $imagevalue,
                    availability = '$availability', opening_time = '$openingTime', closing_time = '$closingTime'
                WHERE courtname = '$courtName' AND city = '$city' AND HostEmail = '$hostEmail'";
        $result = sqlsrv_query($conn, $sql);
        if ($result) {
            $managerMessage = "The court details were updated.";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }
}

else if ($managerAction == "delete_court") {
    $courtName = $_POST['courtname'];
    $city      = $_POST['city'];

    $sql1 = "SELECT COUNT(CourtBookingID) AS bookings FROM dbo.CourtBookings
             WHERE CourtName = '$courtName' AND City = '$city'";
    $ans1 = sqlsrv_query($conn, $sql1);
    $BookingsArray = sqlsrv_fetch_array($ans1);
    $bookings = $BookingsArray['bookings'];

    $sql2 = "SELECT COUNT(OpenPlayBookingID) AS plays FROM dbo.OpenPlayBookings
             WHERE SessionID IN (SELECT SessionID FROM dbo.HostOpenPlaySessions
                                 WHERE HostEmail = '$hostEmail' AND CourtName = '$courtName' AND City = '$city')";
    $ans2 = sqlsrv_query($conn, $sql2);
    $PlaysArray = sqlsrv_fetch_array($ans2);
    $plays = $PlaysArray['plays'];

    if ($bookings > 0 || $plays > 0) {
        $managerMessage = "This court has booking history. Set its status to Unavailable to keep player receipts and history.";
        $managerError = 1;
    } else {
        $sql3 = "DELETE FROM dbo.HostOpenPlaySessions WHERE HostEmail = '$hostEmail' AND CourtName = '$courtName' AND City = '$city'";
        sqlsrv_query($conn, $sql3);
        $sql4 = "DELETE FROM dbo.CourtUnavailableHours WHERE HostEmail = '$hostEmail' AND CourtName = '$courtName' AND City = '$city'";
        sqlsrv_query($conn, $sql4);
        $sql = "DELETE FROM dbo.Courts WHERE courtname = '$courtName' AND city = '$city' AND HostEmail = '$hostEmail'";
        $result = sqlsrv_query($conn, $sql);
        if ($result) {
            $managerMessage = "The court, its unused open-play sessions, and unavailable-hour blocks were deleted.";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }
}

else if ($managerAction == "create_openplay") {
    $sessionName = $_POST['sessionname'];
    $courtName   = $_POST['courtname'];
    $city        = $_POST['city'];
    $playDate    = $_POST['playdate'];
    $startTime   = $_POST['starttime'];
    $endTime     = $_POST['endtime'];
    $fee         = $_POST['fee'];
    $capacity    = $_POST['playercapacity'];

    $sql1 = "SELECT * FROM dbo.Courts
             WHERE courtname = '$courtName' AND city = '$city' AND HostEmail = '$hostEmail' AND availability = 'Available'";
    $ans1 = sqlsrv_query($conn, $sql1);
    $COURT = sqlsrv_fetch_array($ans1);

    $imagePath = "";
    $uploadMessage = "";
    if ($_FILES['openplay_image']['name'] != "") {
        $destination = "images/openplay/";

        $filename = "session_" . basename($_FILES['openplay_image']['name']);

        $targetfilepath = $destination . $filename;

        $allowfile = array('jpeg', 'png', 'jpg', 'gif', 'webp');

        $filetype = pathinfo($targetfilepath, PATHINFO_EXTENSION);

        if (in_array(strtolower($filetype), $allowfile)) {
            $finalfolder = move_uploaded_file($_FILES['openplay_image']['tmp_name'], $targetfilepath);
            if ($finalfolder) {
                $imagePath = $targetfilepath;
            } else {
                $uploadMessage = "The image could not be saved. Check that the images/openplay folder exists.";
            }
        } else {
            $uploadMessage = "Upload a JPG, PNG, GIF, or WebP image.";
        }
    }

    if ($sessionName == "" || $courtName == "" || $city == "" || $playDate == "") {
        $managerMessage = "Complete the open-play session details.";
        $managerError = 1;
    } else if ($startTime >= $endTime || $fee == "" || $fee < 0 || $capacity < 1) {
        $managerMessage = "Check the session times, fee, and player capacity.";
        $managerError = 1;
    } else if ($COURT == null) {
        $managerMessage = "Choose one of your available courts for this session.";
        $managerError = 1;
    } else if ($uploadMessage != "") {
        $managerMessage = $uploadMessage;
        $managerError = 1;
    } else {
        $sql = "INSERT INTO dbo.HostOpenPlaySessions
                (HostEmail, SessionName, CourtName, City, PlayDate, StartTime, EndTime, Fee, PlayerCapacity, ImagePath)
                VALUES ('$hostEmail', '$sessionName', '$courtName', '$city', '$playDate', '$startTime', '$endTime',
                        '$fee', '$capacity', '$imagePath')";
        $result = sqlsrv_query($conn, $sql);
        if ($result) {
            $managerMessage = "The open-play session was created. Submit the form again to add another.";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }
}

else if ($managerAction == "update_openplay") {
    $sessionID   = $_POST['sessionid'];
    $sessionName = $_POST['sessionname'];
    $playDate    = $_POST['playdate'];
    $startTime   = $_POST['starttime'];
    $endTime     = $_POST['endtime'];
    $fee         = $_POST['fee'];
    $capacity    = $_POST['playercapacity'];
    $isActive    = $_POST['isactive'];

    $imagePath = "";
    $uploadMessage = "";
    if ($_FILES['openplay_image']['name'] != "") {
        $destination = "images/openplay/";

        $filename = "session" . $sessionID . "_" . basename($_FILES['openplay_image']['name']);

        $targetfilepath = $destination . $filename;

        $allowfile = array('jpeg', 'png', 'jpg', 'gif', 'webp');

        $filetype = pathinfo($targetfilepath, PATHINFO_EXTENSION);

        if (in_array(strtolower($filetype), $allowfile)) {
            $finalfolder = move_uploaded_file($_FILES['openplay_image']['tmp_name'], $targetfilepath);
            if ($finalfolder) {
                $imagePath = $targetfilepath;
            } else {
                $uploadMessage = "The image could not be saved. Check that the images/openplay folder exists.";
            }
        } else {
            $uploadMessage = "Upload a JPG, PNG, GIF, or WebP image.";
        }
    }

    if ($sessionName == "" || $playDate == "") {
        $managerMessage = "Enter the session name, date, and a valid session.";
        $managerError = 1;
    } else if ($startTime >= $endTime || $fee == "" || $fee < 0 || $capacity < 1) {
        $managerMessage = "Check the session times, fee, and player capacity.";
        $managerError = 1;
    } else if ($isActive != "0" && $isActive != "1") {
        $managerMessage = "Choose whether the session is active or paused.";
        $managerError = 1;
    } else if ($uploadMessage != "") {
        $managerMessage = $uploadMessage;
        $managerError = 1;
    } else {
        if ($imagePath == "") {
            $imagevalue = "ImagePath";
        } else {
            $imagevalue = "'$imagePath'";
        }

        $sql = "UPDATE dbo.HostOpenPlaySessions
                SET SessionName = '$sessionName', PlayDate = '$playDate', StartTime = '$startTime', EndTime = '$endTime',
                    Fee = '$fee', PlayerCapacity = '$capacity', ImagePath = $imagevalue, IsActive = '$isActive'
                WHERE SessionID = '$sessionID' AND HostEmail = '$hostEmail'";
        $result = sqlsrv_query($conn, $sql);
        if ($result) {
            $managerMessage = "The open-play session was updated.";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }
}

else if ($managerAction == "delete_openplay") {
    $sessionID = $_POST['sessionid'];

    $sql1 = "SELECT COUNT(OpenPlayBookingID) AS bookings FROM dbo.OpenPlayBookings WHERE SessionID = '$sessionID'";
    $ans1 = sqlsrv_query($conn, $sql1);
    $BookingsArray = sqlsrv_fetch_array($ans1);
    $bookings = $BookingsArray['bookings'];

    if ($bookings > 0) {
        $managerMessage = "The session could not be deleted because it already has player bookings. Set it to Paused instead.";
        $managerError = 1;
    } else {
        $sql = "DELETE FROM dbo.HostOpenPlaySessions WHERE SessionID = '$sessionID' AND HostEmail = '$hostEmail'";
        $result = sqlsrv_query($conn, $sql);
        if ($result) {
            $managerMessage = "The open-play session was deleted.";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }
}

else if ($managerAction == "block_hours") {
    $courtName = $_POST['courtname'];
    $city      = $_POST['city'];
    $blockDate = $_POST['blockdate'];
    $startTime = $_POST['starttime'];
    $reason    = $_POST['blockreason'];

    $sql1 = "SELECT *,
                    DATEPART(HOUR, opening_time) AS OPENHOUR,
                    DATEPART(MINUTE, opening_time) AS OPENMINUTE,
                    DATEPART(HOUR, closing_time) AS CLOSEHOUR,
                    DATEPART(MINUTE, closing_time) AS CLOSEMINUTE
             FROM dbo.Courts
             WHERE courtname = '$courtName' AND city = '$city' AND HostEmail = '$hostEmail'";
    $ans1 = sqlsrv_query($conn, $sql1);
    $COURT = sqlsrv_fetch_array($ans1);

    $matchingEndTime = "";
    if ($COURT != null) {
        if ($COURT['opening_time'] != null && $COURT['closing_time'] != null) {
            $closeminutes = $COURT['CLOSEHOUR'] * 60 + $COURT['CLOSEMINUTE'];
            $hour = $COURT['OPENHOUR'];
            $minute = $COURT['OPENMINUTE'];
            while (($hour + 1) * 60 + $minute <= $closeminutes) {
                $hourtext = $hour;
                if ($hour < 10) {
                    $hourtext = "0" . $hour;
                }
                $endhourtext = $hour + 1;
                if ($hour + 1 < 10) {
                    $endhourtext = "0" . ($hour + 1);
                }
                $minutetext = $minute;
                if ($minute < 10) {
                    $minutetext = "0" . $minute;
                }
                if ($hourtext . ":" . $minutetext == $startTime) {
                    $matchingEndTime = $endhourtext . ":" . $minutetext;
                }
                $hour = $hour + 1;
            }
        }
    }

    if ($courtName == "" || $city == "" || $blockDate == "" || $startTime == "" || $reason == "") {
        $managerMessage = "Choose a court, date, one-hour schedule time, and reason.";
        $managerError = 1;
    } else if ($COURT == null) {
        $managerMessage = "That court is not assigned to your host account.";
        $managerError = 1;
    } else if ($matchingEndTime == "") {
        $managerMessage = "Choose one of this court's available one-hour schedule slots.";
        $managerError = 1;
    } else {
        $sql = "INSERT INTO dbo.CourtUnavailableHours
                (HostEmail, CourtName, City, BlockDate, StartTime, EndTime, BlockReason)
                VALUES ('$hostEmail', '$courtName', '$city', '$blockDate', '$startTime', '$matchingEndTime', '$reason')";
        $result = sqlsrv_query($conn, $sql);
        if ($result) {
            $managerMessage = "The one-hour court slot was marked unavailable.";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }
}

else if ($managerAction == "remove_block") {
    $blockID = $_POST['blockid'];

    $sql = "DELETE FROM dbo.CourtUnavailableHours WHERE BlockID = '$blockID' AND HostEmail = '$hostEmail'";
    $result = sqlsrv_query($conn, $sql);
    if ($result) {
        $managerMessage = "The unavailable-hours block was removed.";
    } else {
        die(print_r(sqlsrv_errors(), true));
    }
}

$sqlCount1 = "SELECT COUNT(courtname) AS courtcount FROM dbo.Courts WHERE HostEmail = '$hostEmail'";
$ansCount1 = sqlsrv_query($conn, $sqlCount1);
$Count1Array = sqlsrv_fetch_array($ansCount1);
$courtCount = $Count1Array['courtcount'];

$sqlCount2 = "SELECT COUNT(SessionID) AS sessioncount FROM dbo.HostOpenPlaySessions WHERE HostEmail = '$hostEmail' AND IsActive = 1";
$ansCount2 = sqlsrv_query($conn, $sqlCount2);
$Count2Array = sqlsrv_fetch_array($ansCount2);
$activeSessionCount = $Count2Array['sessioncount'];

$sqlCount3 = "SELECT COUNT(CourtBookingID) AS bookingcount FROM dbo.CourtBookings
              WHERE EXISTS (SELECT courtname FROM dbo.Courts
                            WHERE courtname = CourtBookings.CourtName AND city = CourtBookings.City AND HostEmail = '$hostEmail')";
$ansCount3 = sqlsrv_query($conn, $sqlCount3);
$Count3Array = sqlsrv_fetch_array($ansCount3);
$bookingCount = $Count3Array['bookingcount'];

$sqlCourts = "SELECT *,
                     CONVERT(VARCHAR(5), opening_time, 108) AS OpeningTimeText,
                     CONVERT(VARCHAR(5), closing_time, 108) AS ClosingTimeText
              FROM dbo.Courts WHERE HostEmail = '$hostEmail' ORDER BY courtname";
$resultCourts = sqlsrv_query($conn, $sqlCourts);
$resultCourts2 = sqlsrv_query($conn, $sqlCourts);

$sqlSessions = "SELECT *,
                       CONVERT(VARCHAR(10), PlayDate, 23) AS PlayDateText,
                       CONVERT(VARCHAR(5), StartTime, 108) AS StartTimeText,
                       CONVERT(VARCHAR(5), EndTime, 108) AS EndTimeText
                FROM dbo.HostOpenPlaySessions WHERE HostEmail = '$hostEmail'
                ORDER BY PlayDate DESC, StartTime";
$resultSessions = sqlsrv_query($conn, $sqlSessions);

$sqlBlocks = "SELECT *,
                     CONVERT(VARCHAR(10), BlockDate, 23) AS BlockDateText,
                     CONVERT(VARCHAR(5), StartTime, 108) AS StartTimeText,
                     CONVERT(VARCHAR(5), EndTime, 108) AS EndTimeText
              FROM dbo.CourtUnavailableHours WHERE HostEmail = '$hostEmail'
              ORDER BY BlockDate DESC, StartTime";
$resultBlocks = sqlsrv_query($conn, $sqlBlocks);

$sqlBookings = "SELECT *,
                       CONVERT(VARCHAR(10), BookingDate, 23) AS BookingDateText,
                       CONVERT(VARCHAR(5), StartTime, 108) AS StartTimeText
                FROM dbo.CourtBookings
                WHERE EXISTS (SELECT courtname FROM dbo.Courts
                              WHERE courtname = CourtBookings.CourtName AND city = CourtBookings.City AND HostEmail = '$hostEmail')
                ORDER BY BookingDate DESC, StartTime DESC";
$resultBookings = sqlsrv_query($conn, $sqlBookings);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paddle Petal | Host Dashboard</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@500;600;700;800;900&family=Quicksand:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="forms.css">
    <link rel="stylesheet" href="manager.css">
</head>
<body>
    <header class="manager-header sticky-top">
    <a class="manager-brand" href="main.html" aria-label="Paddle Petal home">
        <img src="images/logo.png" alt="Paddle Petal logo">
        <strong>Paddle Petal</strong>
    </a>

    <nav class="manager-nav nav" aria-label="Manager dashboard">
        <a class="nav-link" href="#overview">Overview</a>
        <a class="nav-link" href="#court-rentals">Court rentals</a>
        <a class="nav-link" href="#open-play">Open play</a>
        <a class="nav-link" href="#unavailable-hours">Unavailable hours</a>
        <a class="nav-link" href="#bookings">Bookings</a>
        <form class="link-form" action="court.php" method="POST">
            <?php echo $hidden; ?>
            <input type="hidden" name="searchcourts" value="">
            <button class="nav-link link-button" type="submit">All courts</button>
        </form>
    </nav>

    <div class="manager-account">
        <form class="link-form" action="host-profile.php" method="POST">
            <?php echo $hidden; ?>
            <button class="link-button" type="submit" aria-label="Edit host profile" style="display:inline-flex; align-items:center; gap:8px; color:inherit; text-decoration:none;">
                <?php if ($hostPicture != null && $hostPicture != "") { ?>
                    <img src="<?php echo $hostPicture; ?>" alt="Host profile" style="width:34px; height:34px; border-radius:50%; object-fit:cover;">
                <?php } else { ?>
                    <i class="fa-regular fa-user" aria-hidden="true"></i>
                <?php } ?>
                <span><?php echo $hostName; ?></span>
            </button>
        </form>
        <form class="link-form" action="host-profile.php" method="POST">
            <?php echo $hidden; ?>
            <button class="btn btn-outline-primary btn-sm" type="submit">Edit profile</button>
        </form>
        <a class="btn btn-outline-primary btn-sm" href="logout.php">Log out</a>
    </div>
</header>

    <main class="manager-page">
        <?php if ($managerMessage != "") { ?>
            <?php if ($managerError == 1) { ?>
                <section class="alert alert-danger" role="alert"><?php echo $managerMessage; ?></section>
            <?php } else { ?>
                <section class="alert alert-success" role="status"><?php echo $managerMessage; ?></section>
            <?php } ?>
        <?php } ?>

        <section class="manager-welcome" id="overview">
            <p class="manager-eyebrow">PADDLE PETAL FOR HOSTS</p>
            <h1>Welcome, <?php echo $hostFirstName; ?>.</h1>
            <p>Manage your pickleball courts, open-play sessions, unavailable hours, and bookings.</p>
        </section>

        <section class="row g-3 manager-statistics" aria-label="Dashboard summary">
            <section class="col-12 col-md-4">
                <article class="card manager-stat-card h-100">
                    <section class="card-body">
                        <p class="manager-stat-label">Court rentals</p>
                        <p class="manager-stat-number"><?php echo $courtCount; ?></p>
                        <p class="manager-stat-note">Court listings assigned to your account</p>
                    </section>
                </article>
            </section>

            <section class="col-12 col-md-4">
                <article class="card manager-stat-card h-100">
                    <section class="card-body">
                        <p class="manager-stat-label">Open-play sessions</p>
                        <p class="manager-stat-number"><?php echo $activeSessionCount; ?></p>
                        <p class="manager-stat-note">Active sessions you manage</p>
                    </section>
                </article>
            </section>

            <section class="col-12 col-md-4">
                <article class="card manager-stat-card h-100">
                    <section class="card-body">
                        <p class="manager-stat-label">Court bookings</p>
                        <p class="manager-stat-number"><?php echo $bookingCount; ?></p>
                        <p class="manager-stat-note">Bookings for your courts</p>
                    </section>
                </article>
            </section>
        </section>

        <section class="manager-panel" id="court-rentals">
            <header class="manager-panel-heading">
                <section>
                    <p class="manager-eyebrow">VENUE MANAGEMENT</p>
                    <h2>Court rentals</h2>
                    <p>Create court listings, set operating hours, and update rates, slots, images, and availability.</p>
                </section>
            </header>

            <section class="manager-form-card">
                <h3>Add a court rental</h3>

                <form class="manager-form-grid" action="manager.php#court-rentals" method="POST" enctype="multipart/form-data">
                    <?php echo $hidden; ?>
                    <input type="hidden" name="manager_action" value="create_court">

                    <label>
                        Court name
                        <input name="courtname" type="text" required>
                    </label>

                    <label>
                        City
                        <input name="city" type="text" required>
                    </label>

                    <label>
                        Price per hour
                        <input name="price" type="number" min="0" step="0.01" required>
                    </label>

                    <label>
                        Booking capacity
                        <input name="guest_capacity" type="number" min="1" max="1" value="1" readonly required>
                        <small>One booking slot is available per hour.</small>
                    </label>

                    <label>
                        Opening time
                        <input name="opening_time" type="time" required>
                    </label>

                    <label>
                        Closing time
                        <input name="closing_time" type="time" required>
                    </label>

                    <label class="manager-field-wide">
                        Court image
                        <input name="court_image" type="file" accept=".jpg,.jpeg,.png,.gif,.webp" required>
                        <small>JPG, PNG, GIF, or WebP.</small>
                    </label>

                    <button class="manager-button manager-field-wide" type="submit">
                        Add court rental
                    </button>
                </form>
            </section>

            <section class="manager-subsection-heading">
                <h3>Your editable court listings</h3>
                <p>These are the courts assigned to your host account.</p>
            </section>

            <section class="manager-court-list">
                <?php
                $courtsfound = 0;
                while ($court = sqlsrv_fetch_array($resultCourts)) {
                    $courtsfound = $courtsfound + 1;
                    $courtTitle = $court['courtname'];
                    $courtCity = $court['city'];
                    $courtPrice = $court['price'];
                    $courtAvailability = $court['availability'];
                    $currentCourtImage = $court['image_path'];

                    $hoursText = "Not set";
                    if ($court['OpeningTimeText'] != null && $court['ClosingTimeText'] != null) {
                        $hoursText = $court['OpeningTimeText'] . "&ndash;" . $court['ClosingTimeText'];
                    }

                    $availableSelected = "";
                    $unavailableSelected = "";
                    if ($courtAvailability == "Available") {
                        $availableSelected = "selected";
                    } else {
                        $unavailableSelected = "selected";
                    }

                    if ($currentCourtImage != null && $currentCourtImage != "") {
                        $previewImage = '<img src="' . $currentCourtImage . '" alt="' . $courtTitle . '" data-preview-image>
                                         <div class="manager-preview-placeholder" data-preview-placeholder hidden>Court photo preview</div>';
                    } else {
                        $previewImage = '<img src="" alt="' . $courtTitle . '" data-preview-image hidden>
                                         <div class="manager-preview-placeholder" data-preview-placeholder>Choose a court photo to preview it</div>';
                    }
                ?>
                    <article class="manager-listing-card">
                        <header class="manager-listing-heading">
                            <section>
                                <h3><?php echo $courtTitle; ?></h3>
                                <p><?php echo $courtCity; ?></p>
                                <p>Operating hours: <?php echo $hoursText; ?></p>
                            </section>

                            <p class="manager-status"><?php echo $courtAvailability; ?></p>
                        </header>

                        <form class="manager-court-editor" action="manager.php#court-rentals" method="POST" enctype="multipart/form-data">
                            <?php echo $hidden; ?>
                            <input type="hidden" name="manager_action" value="update_court">
                            <input type="hidden" name="courtname" value="<?php echo $courtTitle; ?>">
                            <input type="hidden" name="city" value="<?php echo $courtCity; ?>">

                            <section class="manager-court-fields manager-form-grid">
                                <label>
                                    Price per hour
                                    <input name="price" type="number" min="0" step="0.01" value="<?php echo $courtPrice; ?>" data-preview-price required>
                                </label>

                                <label>
                                    Booking capacity
                                    <input name="guest_capacity" type="number" min="1" max="1" value="1" readonly data-preview-capacity required>
                                    <small>One booking slot is available per hour.</small>
                                </label>

                                <label>
                                    Opening time
                                    <input name="opening_time" type="time" value="<?php echo $court['OpeningTimeText']; ?>" required>
                                </label>

                                <label>
                                    Closing time
                                    <input name="closing_time" type="time" value="<?php echo $court['ClosingTimeText']; ?>" required>
                                </label>

                                <label>
                                    Listing status
                                    <select name="availability" data-preview-status-select required>
                                        <option value="Available" <?php echo $availableSelected; ?>>Available</option>
                                        <option value="Unavailable" <?php echo $unavailableSelected; ?>>Unavailable</option>
                                    </select>
                                </label>

                                <label class="manager-image-upload-field">
                                    Court photo
                                    <span class="manager-image-upload-button">
                                        <i class="fa-solid fa-camera" aria-hidden="true"></i>
                                        Change image
                                    </span>
                                    <input class="manager-image-input" name="court_image" type="file" accept=".jpg,.jpeg,.png,.gif,.webp" data-preview-file>
                                    <small class="manager-image-filename" data-image-filename>No new image selected. The current photo will be kept.</small>
                                    <small>JPG, PNG, GIF, or WebP.</small>
                                </label>

                                <button class="manager-button manager-field-wide" type="submit">
                                    Save court changes
                                </button>
                            </section>

                            <aside class="manager-booking-preview" aria-label="Court card preview">
                                <header class="manager-preview-heading">
                                    <strong>Court booking preview</strong>
                                    <span class="manager-status" data-preview-status><?php echo $courtAvailability; ?></span>
                                </header>

                                <div class="manager-preview-image">
                                    <?php echo $previewImage; ?>
                                </div>

                                <section class="manager-preview-details">
                                    <h4><?php echo $courtTitle; ?></h4>
                                    <p>
                                        <span><?php echo $courtCity; ?></span>
                                        &middot;
                                        <span data-preview-capacity>1</span>
                                        slot per hour
                                    </p>
                                    <p class="manager-preview-price">
                                        Starts at
                                        <strong data-preview-price>&#8369;<?php echo $courtPrice; ?> / hr</strong>
                                    </p>
                                    <p class="manager-preview-availability">
                                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                        <span data-preview-status-text><?php echo $courtAvailability; ?></span>
                                    </p>
                                </section>
                            </aside>
                        </form>

                        <form action="manager.php#court-rentals" method="POST" onsubmit="return confirm('Delete this court listing? Courts with booking history cannot be deleted.');">
                            <?php echo $hidden; ?>
                            <input type="hidden" name="manager_action" value="delete_court">
                            <input type="hidden" name="courtname" value="<?php echo $courtTitle; ?>">
                            <input type="hidden" name="city" value="<?php echo $courtCity; ?>">
                            <button class="manager-remove-button" type="submit">Delete court</button>
                        </form>
                    </article>
                <?php
                }
                if ($courtsfound == 0) {
                    echo '<section class="manager-empty-state">
                            <h3>No court rentals assigned yet</h3>
                            <p>Add a listing above, or assign an existing court to your host email in the database.</p>
                          </section>';
                }
                ?>
            </section>
        </section>

        <section class="manager-panel" id="open-play">
            <header class="manager-panel-heading">
                <section>
                    <p class="manager-eyebrow">COMMUNITY SESSIONS</p>
                    <h2>Manage open play</h2>
                    <p>Create, update, pause, reactivate, or remove your pickleball open-play sessions.</p>
                </section>
            </header>

            <section class="manager-form-card">
                <h3>Create an open-play session</h3>
                <p class="text-secondary">Submit this form again whenever you want to add another session. Each session is saved separately and appears below.</p>

                <form class="manager-form-grid manager-session-image-editor" action="manager.php#open-play" method="POST" enctype="multipart/form-data">
                    <?php echo $hidden; ?>
                    <input type="hidden" name="manager_action" value="create_openplay">

                    <label>
                        Session name
                        <input name="sessionname" type="text" required>
                    </label>

                    <label>
                        Court name
                        <input name="courtname" type="text" placeholder="Use your court listing name" required>
                    </label>

                    <label>
                        City
                        <input name="city" type="text" required>
                    </label>

                    <label>
                        Date
                        <input name="playdate" type="date" required>
                    </label>

                    <label>
                        Start time
                        <input name="starttime" type="time" required>
                    </label>

                    <label>
                        End time
                        <input name="endtime" type="time" required>
                    </label>

                    <label>
                        Fee per player
                        <input name="fee" type="number" min="0" step="0.01" required>
                    </label>

                    <label>
                        Player capacity
                        <input name="playercapacity" type="number" min="1" step="1" required>
                    </label>

                    <figure class="manager-preview-image manager-field-wide mb-0">
                        <img src="" alt="Open-play image preview" data-session-preview-image hidden>
                        <div class="manager-preview-placeholder" data-session-preview-placeholder>Select an image to preview it here</div>
                    </figure>

                    <label class="manager-image-upload-field manager-field-wide">
                        Session image
                        <span class="manager-image-upload-button">
                            <i class="fa-solid fa-camera" aria-hidden="true"></i>
                            Choose image
                        </span>
                        <input class="manager-image-input" name="openplay_image" type="file" accept=".jpg,.jpeg,.png,.gif,.webp" data-session-image-file>
                        <small data-session-image-filename>No image selected yet.</small>
                        <small>JPG, PNG, GIF, or WebP.</small>
                    </label>

                    <button class="manager-button manager-field-wide" type="submit">
                        Create open-play session
                    </button>
                </form>
            </section>

            <section class="manager-subsection-heading">
                <h3>Your open-play sessions</h3>
                <p>Edit schedule details, status, fee, capacity, and image.</p>
            </section>

            <section class="manager-session-list">
                <?php
                $sessionsfound = 0;
                while ($session = sqlsrv_fetch_array($resultSessions)) {
                    $sessionsfound = $sessionsfound + 1;
                    $sessionID = $session['SessionID'];
                    $sessionImagePath = $session['ImagePath'];

                    $sqlSlots = "SELECT COUNT(OpenPlayBookingID) AS reserved FROM dbo.OpenPlayBookings
                                 WHERE SessionID = '$sessionID' AND BookingStatus = 'Confirmed'";
                    $ansSlots = sqlsrv_query($conn, $sqlSlots);
                    $SlotsArray = sqlsrv_fetch_array($ansSlots);
                    $sessionReservedSlots = $SlotsArray['reserved'];

                    $sqlRoster = "SELECT PlayerName, PlayerEmail,
                                         COUNT(OpenPlayBookingID) AS SlotsReserved,
                                         CONVERT(VARCHAR(16), MIN(CreatedAt), 120) AS JoinedAt
                                  FROM dbo.OpenPlayBookings
                                  WHERE SessionID = '$sessionID' AND BookingStatus = 'Confirmed'
                                  GROUP BY PlayerName, PlayerEmail
                                  ORDER BY PlayerName";
                    $ansRoster = sqlsrv_query($conn, $sqlRoster);
                    $rosterRows = "";
                    $rosterCount = 0;
                    while ($ROSTER = sqlsrv_fetch_array($ansRoster)) {
                        $rosterCount = $rosterCount + 1;
                        $rosterRows = $rosterRows . '<tr>
                                <td>' . $ROSTER['PlayerName'] . '</td>
                                <td>' . $ROSTER['PlayerEmail'] . '</td>
                                <td>' . $ROSTER['SlotsReserved'] . '</td>
                                <td>' . $ROSTER['JoinedAt'] . '</td>
                            </tr>';
                    }

                    $statusText = "Paused";
                    $activeSelected = "";
                    $pausedSelected = "selected";
                    if ($session['IsActive'] == 1) {
                        $statusText = "Active";
                        $activeSelected = "selected";
                        $pausedSelected = "";
                    }

                    if ($sessionImagePath != null && $sessionImagePath != "") {
                        $previewImage = '<img src="' . $sessionImagePath . '" alt="' . $session['SessionName'] . '" data-session-preview-image>
                                         <div class="manager-preview-placeholder" data-session-preview-placeholder hidden>Select an image to preview it here</div>';
                    } else {
                        $previewImage = '<img src="" alt="Open-play image preview" data-session-preview-image hidden>
                                         <div class="manager-preview-placeholder" data-session-preview-placeholder>Select an image to preview it here</div>';
                    }
                ?>
                    <article class="manager-listing-card">
                        <header class="manager-listing-heading">
                            <section>
                                <h3><?php echo $session['SessionName']; ?></h3>
                                <p><?php echo $session['CourtName'] . ", " . $session['City']; ?></p>
                            </section>

                            <p class="manager-status"><?php echo $statusText; ?></p>
                        </header>

                        <p class="text-secondary">
                            <?php echo $session['PlayDateText'] . " &middot; " . $session['StartTimeText'] . "&ndash;" . $session['EndTimeText']; ?>
                        </p>

                        <p class="manager-status">
                            <?php echo $sessionReservedSlots . " / " . $session['PlayerCapacity']; ?> slots reserved
                        </p>

                        <form class="manager-form-grid manager-session-image-editor" action="manager.php#open-play" method="POST" enctype="multipart/form-data">
                            <?php echo $hidden; ?>
                            <input type="hidden" name="manager_action" value="update_openplay">
                            <input type="hidden" name="sessionid" value="<?php echo $sessionID; ?>">

                            <label class="manager-field-wide">
                                Session name
                                <input name="sessionname" type="text" value="<?php echo $session['SessionName']; ?>" required>
                            </label>

                            <label>
                                Date
                                <input name="playdate" type="date" value="<?php echo $session['PlayDateText']; ?>" required>
                            </label>

                            <label>
                                Start time
                                <input name="starttime" type="time" value="<?php echo $session['StartTimeText']; ?>" required>
                            </label>

                            <label>
                                End time
                                <input name="endtime" type="time" value="<?php echo $session['EndTimeText']; ?>" required>
                            </label>

                            <label>
                                Fee per player
                                <input name="fee" type="number" min="0" step="0.01" value="<?php echo $session['Fee']; ?>" required>
                            </label>

                            <label>
                                Player capacity
                                <input name="playercapacity" type="number" min="1" step="1" value="<?php echo $session['PlayerCapacity']; ?>" required>
                            </label>

                            <label>
                                Session status
                                <select name="isactive" required>
                                    <option value="1" <?php echo $activeSelected; ?>>Active</option>
                                    <option value="0" <?php echo $pausedSelected; ?>>Paused</option>
                                </select>
                            </label>

                            <figure class="manager-preview-image manager-field-wide mb-0">
                                <?php echo $previewImage; ?>
                            </figure>

                            <label class="manager-image-upload-field manager-field-wide">
                                Session image
                                <span class="manager-image-upload-button">
                                    <i class="fa-solid fa-camera" aria-hidden="true"></i>
                                    Change image
                                </span>
                                <input class="manager-image-input" name="openplay_image" type="file" accept=".jpg,.jpeg,.png,.gif,.webp" data-session-image-file>
                                <small data-session-image-filename>No new image selected. The current photo will be kept.</small>
                                <small>JPG, PNG, GIF, or WebP.</small>
                            </label>

                            <button class="manager-button manager-field-wide" type="submit">
                                Save session changes
                            </button>
                        </form>

                        <form action="manager.php#open-play" method="POST" onsubmit="return confirm('Delete this open-play session?');">
                            <?php echo $hidden; ?>
                            <input type="hidden" name="manager_action" value="delete_openplay">
                            <input type="hidden" name="sessionid" value="<?php echo $sessionID; ?>">
                            <button class="manager-remove-button" type="submit">Delete session</button>
                        </form>

                        <section class="mt-4">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <h4 class="h5 fw-bold mb-0">Player roster</h4>
                                <span class="manager-status"><?php echo $rosterCount; ?> players</span>
                            </div>

                            <?php if ($rosterCount == 0) { ?>
                                <p class="text-secondary mt-3 mb-0">No players have joined this session yet.</p>
                            <?php } else { ?>
                                <div class="table-responsive mt-3">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th scope="col">Player</th>
                                                <th scope="col">Email</th>
                                                <th scope="col">Slots</th>
                                                <th scope="col">Joined</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php echo $rosterRows; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php } ?>
                        </section>
                    </article>
                <?php
                }
                if ($sessionsfound == 0) {
                    echo '<section class="manager-empty-state">
                            <h3>No open-play sessions yet</h3>
                            <p>Use the form above to create one. Submit it again to add more sessions.</p>
                          </section>';
                }
                ?>
            </section>
        </section>

        <section class="manager-panel" id="unavailable-hours">
            <header class="manager-panel-heading">
                <section>
                    <p class="manager-eyebrow">SCHEDULE CONTROL</p>
                    <h2>Unavailable hours</h2>
                    <p>Record maintenance, holidays, or other court closures.</p>
                </section>
            </header>

            <section class="manager-form-card">
                <h3>Block court hours</h3>

                <form class="manager-form-grid" id="manager-block-hours-form" action="manager.php#unavailable-hours" method="POST">
                    <?php echo $hidden; ?>
                    <input type="hidden" name="manager_action" value="block_hours">

                    <label>
                        Court name
                        <select name="courtname" id="manager-block-court" required>
                            <option value="">Choose one of your courts</option>
                            <?php
                            while ($court = sqlsrv_fetch_array($resultCourts2)) {
                                echo '<option value="' . $court['courtname'] . '"
                                              data-city="' . $court['city'] . '"
                                              data-opening="' . $court['OpeningTimeText'] . '"
                                              data-closing="' . $court['ClosingTimeText'] . '">'
                                      . $court['courtname'] . ' &middot; ' . $court['city'] .
                                     '</option>';
                            }
                            ?>
                        </select>
                        <?php if ($courtCount == 0) { ?>
                            <small>Add a court rental first to block its schedule.</small>
                        <?php } ?>
                    </label>

                    <label>
                        City
                        <input type="text" id="manager-block-city" name="city" readonly required>
                    </label>

                    <label>
                        Date
                        <input name="blockdate" type="date" required>
                    </label>

                    <label>
                        One-hour schedule
                        <select name="starttime" id="manager-block-time" required disabled>
                            <option value="">Choose a court first</option>
                        </select>
                        <small id="manager-block-time-help">Time choices follow the selected court's saved opening hours.</small>
                    </label>

                    <label class="manager-field-wide">
                        Reason
                        <input name="blockreason" type="text" placeholder="Maintenance, holiday, or other closure" required>
                    </label>

                    <button class="manager-button manager-field-wide" type="submit" <?php if ($courtCount == 0) { echo "disabled"; } ?>>
                        Block this one-hour slot
                    </button>
                </form>
            </section>

            <section class="manager-block-list">
                <h3>Saved unavailable hours</h3>

                <?php
                $blocksfound = 0;
                while ($block = sqlsrv_fetch_array($resultBlocks)) {
                    $blocksfound = $blocksfound + 1;
                    echo '<article class="manager-block-row">
                            <section>
                                <h4>' . $block['CourtName'] . ' &middot; ' . $block['City'] . '</h4>
                                <p>' . $block['BlockDateText'] . ', ' . $block['StartTimeText'] . '&ndash;' . $block['EndTimeText'] . '</p>
                                <p>' . $block['BlockReason'] . '</p>
                            </section>

                            <form action="manager.php#unavailable-hours" method="POST">
                                ' . $hidden . '
                                <input type="hidden" name="manager_action" value="remove_block">
                                <input type="hidden" name="blockid" value="' . $block['BlockID'] . '">
                                <button class="manager-remove-button" type="submit">Remove block</button>
                            </form>
                          </article>';
                }
                if ($blocksfound == 0) {
                    echo '<p class="manager-empty-state">No unavailable hours have been added.</p>';
                }
                ?>
            </section>
        </section>

        <section class="manager-panel" id="bookings">
            <header class="manager-panel-heading">
                <section>
                    <p class="manager-eyebrow">BOOKING MONITOR</p>
                    <h2>Court bookings</h2>
                    <p>Reservations made on courts assigned to your host account, newest first.</p>
                </section>
            </header>

            <?php
            $bookingsfound = 0;
            while ($booking = sqlsrv_fetch_array($resultBookings)) {
                $bookingsfound = $bookingsfound + 1;
                echo '<article class="manager-booking-row">
                        <section>
                            <h3>' . $booking['CourtName'] . '</h3>
                            <p>' . $booking['City'] . '</p>
                            <p>' . $booking['PlayerName'] . ' &middot; ' . $booking['PlayerEmail'] . '</p>
                        </section>

                        <section class="manager-booking-time">
                            <p>' . $booking['BookingDateText'] . '</p>
                            <p>' . $booking['StartTimeText'] . '</p>
                        </section>

                        <strong>&#8369;' . $booking['HourlyRate'] . '</strong>
                      </article>';
            }
            if ($bookingsfound == 0) {
                echo '<section class="manager-empty-state">
                        <h3>No court bookings yet</h3>
                        <p>Bookings for your court rentals will appear here.</p>
                      </section>';
            }
            ?>
        </section>

        <footer class="manager-footer">
            <p>&copy; 2026 Paddle Petal. All rights reserved.</p>
        </footer>
    </main>

    <script>
        document.querySelectorAll(".manager-court-editor").forEach(function (form) {
            var priceInput = form.querySelector("input[data-preview-price]");
            var capacityInput = form.querySelector("input[data-preview-capacity]");
            var statusSelect = form.querySelector("[data-preview-status-select]");
            var fileInput = form.querySelector("[data-preview-file]");
            var previewPrice = form.querySelector(".manager-preview-price strong");
            var previewCapacity = form.querySelector(".manager-preview-details [data-preview-capacity]");
            var previewStatus = form.querySelector(".manager-preview-heading [data-preview-status]");
            var previewAvailabilityText = form.querySelector("[data-preview-status-text]");
            var previewImage = form.querySelector("[data-preview-image]");
            var previewPlaceholder = form.querySelector("[data-preview-placeholder]");
            var fileName = form.querySelector("[data-image-filename]");
            var oldObjectUrl = "";

            function updatePrice() {
                var price = parseFloat(priceInput.value);
                previewPrice.textContent = Number.isNaN(price)
                    ? "₱0.00 / hr"
                    : "₱" + price.toFixed(2) + " / hr";
            }

            function updateCapacity() {
                previewCapacity.textContent = capacityInput.value || "1";
            }

            function updateStatus() {
                var status = statusSelect.value || "Unavailable";
                previewStatus.textContent = status;
                previewAvailabilityText.textContent = status;
            }

            function updateImage() {
                var selectedFile = fileInput.files && fileInput.files[0];

                if (oldObjectUrl !== "") {
                    URL.revokeObjectURL(oldObjectUrl);
                    oldObjectUrl = "";
                }

                if (selectedFile) {
                    oldObjectUrl = URL.createObjectURL(selectedFile);
                    previewImage.src = oldObjectUrl;
                    previewImage.hidden = false;
                    previewPlaceholder.hidden = true;
                    fileName.textContent = selectedFile.name;
                } else {
                    fileName.textContent = "No new image selected. The current photo will be kept.";
                }
            }

            priceInput.addEventListener("input", updatePrice);
            capacityInput.addEventListener("input", updateCapacity);
            statusSelect.addEventListener("change", updateStatus);
            fileInput.addEventListener("change", updateImage);
        });

        document.querySelectorAll(".manager-session-image-editor").forEach(function (form) {
            var fileInput = form.querySelector("[data-session-image-file]");
            var previewImage = form.querySelector("[data-session-preview-image]");
            var previewPlaceholder = form.querySelector("[data-session-preview-placeholder]");
            var fileName = form.querySelector("[data-session-image-filename]");
            var oldObjectUrl = "";

            if (!fileInput || !previewImage || !previewPlaceholder || !fileName) {
                return;
            }

            fileInput.addEventListener("change", function () {
                var selectedFile = fileInput.files && fileInput.files[0];

                if (oldObjectUrl !== "") {
                    URL.revokeObjectURL(oldObjectUrl);
                    oldObjectUrl = "";
                }

                if (selectedFile) {
                    oldObjectUrl = URL.createObjectURL(selectedFile);
                    previewImage.src = oldObjectUrl;
                    previewImage.hidden = false;
                    previewPlaceholder.hidden = true;
                    fileName.textContent = selectedFile.name;
                } else {
                    fileName.textContent = "No new image selected. The current photo will be kept.";
                }
            });
        });

        (function () {
            var courtSelect = document.getElementById("manager-block-court");
            var cityInput = document.getElementById("manager-block-city");
            var timeSelect = document.getElementById("manager-block-time");
            var timeHelp = document.getElementById("manager-block-time-help");

            if (!courtSelect || !cityInput || !timeSelect) {
                return;
            }

            function toMinutes(timeText) {
                var parts = (timeText || "").split(":");

                if (parts.length < 2) {
                    return -1;
                }

                var hour = parseInt(parts[0], 10);
                var minute = parseInt(parts[1], 10);

                if (Number.isNaN(hour) || Number.isNaN(minute)) {
                    return -1;
                }

                return (hour * 60) + minute;
            }

            function padTimePart(value) {
                return String(value).padStart(2, "0");
            }

            function formatClock(totalMinutes) {
                var hour24 = Math.floor(totalMinutes / 60);
                var minute = totalMinutes % 60;
                var suffix = hour24 >= 12 ? "PM" : "AM";
                var hour12 = hour24 % 12;

                if (hour12 === 0) {
                    hour12 = 12;
                }

                return hour12 + ":" + padTimePart(minute) + " " + suffix;
            }

            function loadCourtSchedule() {
                var selectedOption = courtSelect.options[courtSelect.selectedIndex];
                var city = selectedOption ? selectedOption.getAttribute("data-city") : "";
                var opening = selectedOption ? selectedOption.getAttribute("data-opening") : "";
                var closing = selectedOption ? selectedOption.getAttribute("data-closing") : "";

                cityInput.value = city || "";
                timeSelect.innerHTML = "";

                var placeholder = document.createElement("option");
                placeholder.value = "";
                placeholder.textContent = city ? "Choose an hour to block" : "Choose a court first";
                timeSelect.appendChild(placeholder);

                var openingMinutes = toMinutes(opening);
                var closingMinutes = toMinutes(closing);
                var optionCount = 0;

                if (openingMinutes >= 0 && closingMinutes > openingMinutes) {
                    for (
                        var startMinutes = openingMinutes;
                        startMinutes + 60 <= closingMinutes;
                        startMinutes += 60
                    ) {
                        var endMinutes = startMinutes + 60;
                        var option = document.createElement("option");
                        var hourValue = Math.floor(startMinutes / 60);
                        var minuteValue = startMinutes % 60;

                        option.value = padTimePart(hourValue) + ":" + padTimePart(minuteValue);
                        option.textContent = formatClock(startMinutes) + " – " + formatClock(endMinutes);
                        timeSelect.appendChild(option);
                        optionCount++;
                    }
                }

                timeSelect.disabled = optionCount === 0;

                if (timeHelp) {
                    if (!city) {
                        timeHelp.textContent = "Time choices follow the selected court's saved opening hours.";
                    } else if (optionCount === 0) {
                        timeHelp.textContent = "This court has no complete one-hour slots in its saved hours.";
                    } else {
                        timeHelp.textContent = "Each choice blocks exactly one hour.";
                    }
                }
            }

            courtSelect.addEventListener("change", loadCourtSchedule);
            loadCourtSchedule();
        }());
    </script>
</body>
</html>
