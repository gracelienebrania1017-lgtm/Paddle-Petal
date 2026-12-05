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
$bookingType = "";
if ($_POST) {
    $loginemail    = $_POST['loginemail'];
    $loginpassword = $_POST['loginpassword'];
    $bookingType   = $_POST['bookingtype'];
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
$playerName = $user['firstname'] . " " . $user['lastname'];


$sqlToday = "SELECT CONVERT(VARCHAR(10), GETDATE(), 23) AS TODAY,
                    DATEPART(HOUR, GETDATE()) AS NOWHOUR,
                    DATEPART(MINUTE, GETDATE()) AS NOWMINUTE";
$ansToday = sqlsrv_query($conn, $sqlToday);
$TodayArray = sqlsrv_fetch_array($ansToday);
$today = $TodayArray['TODAY'];
$nowminutes = $TodayArray['NOWHOUR'] * 60 + $TodayArray['NOWMINUTE'];


$bookingSuccess = 0;
$bookingMessage = "";
$bookingConfirmation = "";
$bookingPrice = 0;


$backPage = "profile.php";
$backFields = "";


if ($bookingType == "cancel_court") {
    $courtBookingID = $_POST['courtbookingid'];


    $sql1 = "SELECT *,
                    CONVERT(VARCHAR(10), BookingDate, 23) AS BookingDateText,
                    CONVERT(VARCHAR(5), StartTime, 108) AS StartTimeText,
                    DATEPART(HOUR, StartTime) AS StartHour,
                    DATEPART(MINUTE, StartTime) AS StartMinute
             FROM dbo.CourtBookings
             WHERE CourtBookingID = '$courtBookingID'
               AND PlayerEmail = '$loginemail'
               AND BookingStatus = 'Confirmed'";
    $ans1 = sqlsrv_query($conn, $sql1);
    $BOOKING = sqlsrv_fetch_array($ans1);


    $started = 0;
    if ($BOOKING != null) {
        if ($BOOKING['BookingDateText'] < $today) {
            $started = 1;
        } else if ($BOOKING['BookingDateText'] == $today) {
            if ($BOOKING['StartHour'] * 60 + $BOOKING['StartMinute'] <= $nowminutes) {
                $started = 1;
            }
        }
    }

    if ($BOOKING == null) {
        $bookingMessage = "This active court booking could not be found.";
    } else if ($started == 1) {
        $bookingMessage = "This court time has already started or passed.";
    } else {

        $sql = "UPDATE dbo.CourtBookings SET BookingStatus = 'Cancelled'
                WHERE CourtBookingID = '$courtBookingID' AND PlayerEmail = '$loginemail'";
        $result = sqlsrv_query($conn, $sql);
        if ($result) {
            $bookingSuccess = 1;
            $bookingConfirmation = $BOOKING['CourtName'] . " - " . $BOOKING['BookingDateText'] . " at " . $BOOKING['StartTimeText'] . " - the court hour is available again.";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }


} else if ($bookingType == "court") {
    $courtName   = $_POST['courtname'];
    $city        = $_POST['city'];
    $bookingDate = $_POST['bookingdate'];
    $bookingTime = $_POST['bookingtime'];


    $backPage = "court-details.php#available-schedule";
    $backFields = '<input type="hidden" name="courtname" value="' . $courtName . '">
                   <input type="hidden" name="city" value="' . $city . '">
                   <input type="hidden" name="bookingdate" value="' . $bookingDate . '">';


    $sql1 = "SELECT *,
                    DATEPART(HOUR, opening_time) AS OPENHOUR,
                    DATEPART(MINUTE, opening_time) AS OPENMINUTE,
                    DATEPART(HOUR, closing_time) AS CLOSEHOUR,
                    DATEPART(MINUTE, closing_time) AS CLOSEMINUTE
             FROM dbo.Courts
             WHERE courtname = '$courtName' AND city = '$city' AND availability = 'Available'";
    $ans1 = sqlsrv_query($conn, $sql1);
    $COURT = sqlsrv_fetch_array($ans1);


    $startminutes = 0;
    $endTime = "";
    if ($bookingTime != "") {
        $sql2 = "SELECT DATEPART(HOUR, '$bookingTime') AS H, DATEPART(MINUTE, '$bookingTime') AS M";
        $ans2 = sqlsrv_query($conn, $sql2);
        $TimeArray = sqlsrv_fetch_array($ans2);
        $startminutes = $TimeArray['H'] * 60 + $TimeArray['M'];

        $endhour = $TimeArray['H'] + 1;
        if ($endhour < 10) {
            $endhour = "0" . $endhour;
        }
        $endminute = $TimeArray['M'];
        if ($endminute < 10) {
            $endminute = "0" . $endminute;
        }
        $endTime = $endhour . ":" . $endminute;
    }


    $openminutes = 0;
    $closeminutes = 0;
    if ($COURT != null) {
        if ($COURT['opening_time'] != null && $COURT['closing_time'] != null) {
            $openminutes = $COURT['OPENHOUR'] * 60 + $COURT['OPENMINUTE'];
            $closeminutes = $COURT['CLOSEHOUR'] * 60 + $COURT['CLOSEMINUTE'];
        }
    }


    $sql3 = "SELECT * FROM dbo.CourtUnavailableHours
             WHERE CourtName = '$courtName' AND City = '$city' AND BlockDate = '$bookingDate'
               AND StartTime < '$endTime' AND EndTime > '$bookingTime'";
    $ans3 = sqlsrv_query($conn, $sql3);
    $BLOCK = sqlsrv_fetch_array($ans3);


    $sql4 = "SELECT COUNT(CourtBookingID) AS booked FROM dbo.CourtBookings
             WHERE CourtName = '$courtName' AND City = '$city' AND BookingDate = '$bookingDate'
               AND StartTime = '$bookingTime' AND BookingStatus = 'Confirmed'";
    $ans4 = sqlsrv_query($conn, $sql4);
    $BookedArray = sqlsrv_fetch_array($ans4);
    $booked = $BookedArray['booked'];


    if ($COURT == null) {
        $bookingMessage = "This court is no longer available.";
    } else if ($bookingDate == "" || $bookingDate < $today) {
        $bookingMessage = "Choose a valid booking date.";
    } else if ($bookingTime == "") {
        $bookingMessage = "Choose one valid court time.";
    } else if ($bookingDate == $today && $startminutes <= $nowminutes) {
        $bookingMessage = "The selected court time has already passed.";
    } else if ($closeminutes == 0) {
        $bookingMessage = "This court has no operating hours saved.";
    } else if ($startminutes < $openminutes || $startminutes + 60 > $closeminutes) {
        $bookingMessage = "Choose an hour within this court's operating hours.";
    } else if ($BLOCK != null) {
        $bookingMessage = "This court hour is blocked. Choose another time.";
    } else if ($booked > 0) {
        $bookingMessage = "This hour is already booked. Choose another time.";
    } else {
        $bookingPrice = $COURT['price'];


        $sql = "INSERT INTO dbo.CourtBookings
                (CourtName, City, PlayerEmail, PlayerName, BookingDate, StartTime,
                 HourlyRate, BookingStatus, CreatedAt)
                VALUES ('$courtName', '$city', '$loginemail', '$playerName', '$bookingDate', '$bookingTime',
                        '$bookingPrice', 'Confirmed', GETDATE())";
        $result = sqlsrv_query($conn, $sql);
        if ($result) {
            $bookingSuccess = 1;
            $bookingConfirmation = $courtName . " - " . $bookingDate . " at " . $bookingTime;
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }


} else if ($bookingType == "openplay") {
    $sessionID   = $_POST['session_id'];
    $slotsToBook = $_POST['slots_to_book'];


    $backPage = "openplay.php";
    $backFields = '<input type="hidden" name="searchsessions" value="">';


    $sql1 = "SELECT *,
                    CONVERT(VARCHAR(10), PlayDate, 23) AS PlayDateText,
                    CONVERT(VARCHAR(5), StartTime, 108) AS StartTimeText,
                    DATEPART(HOUR, StartTime) AS StartHour,
                    DATEPART(MINUTE, StartTime) AS StartMinute
             FROM dbo.HostOpenPlaySessions
             WHERE SessionID = '$sessionID' AND IsActive = 1";
    $ans1 = sqlsrv_query($conn, $sql1);
    $SESSION = sqlsrv_fetch_array($ans1);


    $sql2 = "SELECT COUNT(OpenPlayBookingID) AS booked FROM dbo.OpenPlayBookings
             WHERE SessionID = '$sessionID' AND BookingStatus = 'Confirmed'";
    $ans2 = sqlsrv_query($conn, $sql2);
    $BookedArray = sqlsrv_fetch_array($ans2);
    $bookedSlots = $BookedArray['booked'];

    $sql3 = "SELECT COUNT(OpenPlayBookingID) AS mine FROM dbo.OpenPlayBookings
             WHERE SessionID = '$sessionID' AND PlayerEmail = '$loginemail' AND BookingStatus = 'Confirmed'";
    $ans3 = sqlsrv_query($conn, $sql3);
    $MineArray = sqlsrv_fetch_array($ans3);
    $mySlots = $MineArray['mine'];


    $started = 0;
    $remainingSlots = 0;
    if ($SESSION != null) {
        if ($SESSION['PlayDateText'] < $today) {
            $started = 1;
        } else if ($SESSION['PlayDateText'] == $today) {
            if ($SESSION['StartHour'] * 60 + $SESSION['StartMinute'] <= $nowminutes) {
                $started = 1;
            }
        }
        $remainingSlots = $SESSION['PlayerCapacity'] - $bookedSlots;
    }


    if ($SESSION == null) {
        $bookingMessage = "This open-play session is no longer available.";
    } else if ($started == 1) {
        $bookingMessage = "This session has already started or passed.";
    } else if ($slotsToBook < 1) {
        $bookingMessage = "Choose a valid number of slots.";
    } else if ($mySlots > 0) {
        $bookingMessage = "You have already joined this open-play session.";
    } else if ($slotsToBook > $remainingSlots) {
        $bookingMessage = "There are only " . $remainingSlots . " slot(s) left.";
    } else {
        $sessionName = $SESSION['SessionName'];
        $playDate = $SESSION['PlayDateText'];
        $startTime = $SESSION['StartTimeText'];
        $fee = $SESSION['Fee'];


        $saved = 0;
        while ($saved < $slotsToBook) {
            $sql = "INSERT INTO dbo.OpenPlayBookings
                    (SessionID, PlaceName, PlayerEmail, PlayerName, BookingDate, StartTime,
                     Fee, BookingStatus, CreatedAt)
                    VALUES ('$sessionID', '$sessionName', '$loginemail', '$playerName', '$playDate', '$startTime',
                            '$fee', 'Confirmed', GETDATE())";
            $result = sqlsrv_query($conn, $sql);
            if ($result == false) {
                die(print_r(sqlsrv_errors(), true));
            }
            $saved = $saved + 1;
        }

        $bookingSuccess = 1;
        $bookingPrice = $fee * $slotsToBook;
        $bookingConfirmation = $sessionName . " at " . $SESSION['CourtName'] . ", " . $SESSION['City']
            . " - " . $playDate . " at " . $startTime . " - " . $slotsToBook . " slot(s)";
    }


} else if ($bookingType == "leave_openplay") {
    $sessionID = $_POST['session_id'];


    $sql1 = "SELECT *,
                    CONVERT(VARCHAR(10), PlayDate, 23) AS PlayDateText,
                    CONVERT(VARCHAR(5), StartTime, 108) AS StartTimeText,
                    DATEPART(HOUR, StartTime) AS StartHour,
                    DATEPART(MINUTE, StartTime) AS StartMinute
             FROM dbo.HostOpenPlaySessions
             WHERE SessionID = '$sessionID'";
    $ans1 = sqlsrv_query($conn, $sql1);
    $SESSION = sqlsrv_fetch_array($ans1);


    $sql2 = "SELECT COUNT(OpenPlayBookingID) AS mine FROM dbo.OpenPlayBookings
             WHERE SessionID = '$sessionID' AND PlayerEmail = '$loginemail' AND BookingStatus = 'Confirmed'";
    $ans2 = sqlsrv_query($conn, $sql2);
    $MineArray = sqlsrv_fetch_array($ans2);
    $mySlots = $MineArray['mine'];


    $started = 0;
    if ($SESSION != null) {
        if ($SESSION['PlayDateText'] < $today) {
            $started = 1;
        } else if ($SESSION['PlayDateText'] == $today) {
            if ($SESSION['StartHour'] * 60 + $SESSION['StartMinute'] <= $nowminutes) {
                $started = 1;
            }
        }
    }


    if ($SESSION == null) {
        $bookingMessage = "The selected session could not be found.";
    } else if ($started == 1) {
        $bookingMessage = "This session has already started or passed.";
    } else if ($mySlots == 0) {
        $bookingMessage = "No active reservation was found for this session.";
    } else {

        $sql = "UPDATE dbo.OpenPlayBookings SET BookingStatus = 'Cancelled'
                WHERE SessionID = '$sessionID' AND PlayerEmail = '$loginemail' AND BookingStatus = 'Confirmed'";
        $result = sqlsrv_query($conn, $sql);
        if ($result) {
            $bookingSuccess = 1;
            $bookingConfirmation = $SESSION['SessionName'] . " - " . $SESSION['PlayDateText'] . " at " . $SESSION['StartTimeText']
                . " - " . $mySlots . " slot(s) are available again.";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }

} else {
    $bookingMessage = "Submit a booking or cancellation from your account.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paddle Petal | Booking status</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@500;600;700;800;900&family=Quicksand:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="forms.css">
    <link rel="stylesheet" href="court.css">
    <link rel="stylesheet" href="court-details.css">
</head>
<body>
    <header class="court-header">
        <section class="header-inner">
            <a class="brand-mark" href="main.html" aria-label="Paddle Petal home">
                <img class="brand-icon" src="images/logo.png" alt="Paddle Petal logo">
                <strong class="brand-name">Paddle Petal</strong>
            </a>

            <nav class="main-navigation" aria-label="Main navigation">
                <form class="link-form" action="court.php#courts" method="POST">
                    <?php echo $hidden; ?>
                    <input type="hidden" name="searchcourts" value="">
                    <button class="nav-link link-button" type="submit">Book a court</button>
                </form>
                <form class="link-form" action="openplay.php" method="POST">
                    <?php echo $hidden; ?>
                    <input type="hidden" name="searchsessions" value="">
                    <button class="nav-link link-button" type="submit">Open play</button>
                </form>
            </nav>

            <section class="account-controls">
                <form class="link-form" action="profile.php" method="POST">
                    <?php echo $hidden; ?>
                    <button class="profile-display text-decoration-none link-button" type="submit">
                        <strong class="profile-icon" aria-hidden="true">
                            <i class="fa-regular fa-user"></i>
                        </strong>
                        <p class="profile-name"><?php echo $playerName; ?></p>
                    </button>
                </form>
            </section>
        </section>
    </header>

    <main class="container py-5">
        <h1 class="mb-3">Booking status</h1>

        <?php if ($bookingMessage != "") { ?>
            <section class="alert alert-danger" role="alert">
                <h2 class="h5">Booking not completed</h2>
                <p class="mb-3"><?php echo $bookingMessage; ?></p>
                <form action="<?php echo $backPage; ?>" method="POST">
                    <?php echo $hidden; ?>
                    <?php echo $backFields; ?>
                    <button class="btn btn-primary" type="submit">Back</button>
                </form>
            </section>
        <?php } ?>

        <?php if ($bookingSuccess == 1) { ?>
            <p>Your request was completed successfully.</p>
        <?php } ?>
    </main>

    <section class="modal fade" id="booking-confirmation-modal" tabindex="-1" aria-labelledby="booking-confirmation-title" aria-hidden="true">
        <section class="modal-dialog modal-dialog-centered">
            <article class="modal-content booking-modal-content">
                <header class="modal-header">
                    <h2 class="modal-title fs-5" id="booking-confirmation-title">
                        <?php
                        if ($bookingType == "cancel_court") {
                            echo "Court booking cancelled";
                        } else if ($bookingType == "leave_openplay") {
                            echo "Open-play reservation cancelled";
                        } else {
                            echo "Booking successful!";
                        }
                        ?>
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </header>

                <section class="modal-body">
                    <p class="booking-success-message">
                        <?php
                        if ($bookingType == "cancel_court") {
                            echo "Your court hour is available again.";
                        } else if ($bookingType == "leave_openplay") {
                            echo "Your reserved session slots are available again.";
                        } else {
                            echo "Your booking was saved successfully.";
                        }
                        ?>
                    </p>

                    <p class="booking-confirmation-details"><?php echo $bookingConfirmation; ?></p>

                    <?php if ($bookingType == "court" || $bookingType == "openplay") { ?>
                        <p class="booking-demo-note">Total fee: &#8369;<?php echo $bookingPrice; ?></p>
                    <?php } ?>
                </section>

                <footer class="modal-footer">
                    <form action="<?php echo $backPage; ?>" method="POST">
                        <?php echo $hidden; ?>
                        <?php echo $backFields; ?>
                        <button class="btn btn-primary" type="submit">Done</button>
                    </form>
                </footer>
            </article>
        </section>
    </section>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>

    <?php if ($bookingSuccess == 1) { ?>
        <script>
            bootstrap.Modal.getOrCreateInstance(
                document.getElementById("booking-confirmation-modal")
            ).show();
        </script>
    <?php } ?>
</body>
</html>
