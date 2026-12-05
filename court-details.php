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
$courtname = "";
$city = "";
$bookingdate = "";
if ($_POST) {
    $loginemail    = $_POST['loginemail'];
    $loginpassword = $_POST['loginpassword'];
    $courtname     = $_POST['courtname'];
    $city          = $_POST['city'];
    $bookingdate   = $_POST['bookingdate'];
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
$firstname = $user['firstname'];
$lastname = $user['lastname'];

$sqlToday = "SELECT CONVERT(VARCHAR(10), GETDATE(), 23) AS TODAY,
                    DATEPART(HOUR, GETDATE()) AS NOWHOUR,
                    DATEPART(MINUTE, GETDATE()) AS NOWMINUTE";
$ansToday = sqlsrv_query($conn, $sqlToday);
$TodayArray = sqlsrv_fetch_array($ansToday);
$today = $TodayArray['TODAY'];
$nowminutes = $TodayArray['NOWHOUR'] * 60 + $TodayArray['NOWMINUTE'];

if ($bookingdate == "") {
    $bookingdate = $today;
}
if ($bookingdate < $today) {
    $bookingdate = $today;
}

$sqlCourt = "SELECT *,
                    DATEPART(HOUR, opening_time) AS OPENHOUR,
                    DATEPART(MINUTE, opening_time) AS OPENMINUTE,
                    DATEPART(HOUR, closing_time) AS CLOSEHOUR,
                    DATEPART(MINUTE, closing_time) AS CLOSEMINUTE,
                    CONVERT(VARCHAR(5), opening_time, 108) AS OPENTEXT,
                    CONVERT(VARCHAR(5), closing_time, 108) AS CLOSETEXT
             FROM dbo.Courts
             WHERE courtname = '$courtname' AND city = '$city' AND availability = 'Available'";
$ansCourt = sqlsrv_query($conn, $sqlCourt);
if ($ansCourt == false) {
    die(print_r(sqlsrv_errors(), true));
}
$court = sqlsrv_fetch_array($ansCourt);
if ($court == null) {
    header("Location: court.php");
    exit;
}

$hostemail = $court['HostEmail'];
$sqlHost = "SELECT firstname, lastname FROM dbo.Users WHERE playeremail = '$hostemail'";
$ansHost = sqlsrv_query($conn, $sqlHost);
$HOST = sqlsrv_fetch_array($ansHost);
$hostName = "Court host";
if ($HOST != null) {
    $hostName = $HOST['firstname'] . " " . $HOST['lastname'];
}

$hoursNotSet = 0;
$hoursInvalid = 0;
if ($court['opening_time'] == null || $court['closing_time'] == null) {
    $hoursNotSet = 1;
} else {
    $openminutes = $court['OPENHOUR'] * 60 + $court['OPENMINUTE'];
    $closeminutes = $court['CLOSEHOUR'] * 60 + $court['CLOSEMINUTE'];
    if ($closeminutes <= $openminutes) {
        $hoursInvalid = 1;
    }
}

$timeOptions = "";
$hasBookableTime = 0;
if ($hoursNotSet == 0 && $hoursInvalid == 0) {
    $hour = $court['OPENHOUR'];
    $minute = $court['OPENMINUTE'];

    while (($hour + 1) * 60 + $minute <= $closeminutes) {
        $endhour = $hour + 1;
        $hourtext = $hour;
        if ($hour < 10) {
            $hourtext = "0" . $hour;
        }
        $endhourtext = $endhour;
        if ($endhour < 10) {
            $endhourtext = "0" . $endhour;
        }
        $minutetext = $minute;
        if ($minute < 10) {
            $minutetext = "0" . $minute;
        }
        $starttime = $hourtext . ":" . $minutetext;
        $endtime = $endhourtext . ":" . $minutetext;

        $ampm = "AM";
        $hour12 = $hour;
        if ($hour >= 12) {
            $ampm = "PM";
        }
        if ($hour > 12) {
            $hour12 = $hour - 12;
        }
        if ($hour == 0) {
            $hour12 = 12;
        }
        $endampm = "AM";
        $endhour12 = $endhour;
        if ($endhour >= 12) {
            $endampm = "PM";
        }
        if ($endhour > 12) {
            $endhour12 = $endhour - 12;
        }
        $label = $hour12 . ":" . $minutetext . " " . $ampm . " - " . $endhour12 . ":" . $minutetext . " " . $endampm;

        $sqlBooked = "SELECT COUNT(CourtBookingID) AS booked FROM dbo.CourtBookings
                      WHERE CourtName = '$courtname' AND City = '$city'
                        AND BookingDate = '$bookingdate' AND StartTime = '$starttime'
                        AND BookingStatus = 'Confirmed'";
        $ansBooked = sqlsrv_query($conn, $sqlBooked);
        $BookedArray = sqlsrv_fetch_array($ansBooked);
        $booked = $BookedArray['booked'];

        $sqlBlocked = "SELECT * FROM dbo.CourtUnavailableHours
                       WHERE CourtName = '$courtname' AND City = '$city' AND HostEmail = '$hostemail'
                         AND BlockDate = '$bookingdate'
                         AND StartTime < '$endtime' AND EndTime > '$starttime'";
        $ansBlocked = sqlsrv_query($conn, $sqlBlocked);
        $BLOCK = sqlsrv_fetch_array($ansBlocked);

        $isPast = 0;
        if ($bookingdate == $today) {
            if ($hour * 60 + $minute <= $nowminutes) {
                $isPast = 1;
            }
        }

        if ($BLOCK != null) {
            $timeOptions = $timeOptions . '<option value="" disabled>' . $label . ' - Blocked by admin: ' . $BLOCK['BlockReason'] . '</option>';
        } else if ($isPast == 1) {
            $timeOptions = $timeOptions . '<option value="" disabled>' . $label . ' - Past time</option>';
        } else if ($booked > 0) {
            $timeOptions = $timeOptions . '<option value="" disabled>' . $label . ' - Already booked</option>';
        } else {
            $timeOptions = $timeOptions . '<option value="' . $starttime . '">' . $label . ' - 1 slot</option>';
            $hasBookableTime = 1;
        }

        $hour = $hour + 1;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $courtname; ?> | Paddle Petal</title>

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
                    <button class="nav-link active link-button" type="submit" aria-current="page">Book a court</button>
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
                    <button class="profile-display text-decoration-none link-button" type="submit" aria-label="Open and edit your profile">
                        <strong class="profile-icon" aria-hidden="true">
                            <i class="fa-regular fa-user"></i>
                        </strong>
                        <p class="profile-name"><?php echo $firstname . " " . $lastname; ?></p>
                    </button>
                </form>
            </section>
        </section>
    </header>

    <main>
        <section class="court-detail-section">
            <form class="link-form" action="court.php#courts" method="POST">
                <?php echo $hidden; ?>
                <input type="hidden" name="searchcourts" value="">
                <button class="back-to-courts link-button" type="submit">
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                    Back to courts
                </button>
            </form>

            <section class="court-detail-layout">
                <figure class="court-detail-photo">
                    <img src="<?php echo $court['image_path']; ?>" alt="<?php echo $courtname; ?>">
                </figure>

                <article class="court-detail-information">
                    <header class="court-detail-header">
                        <section class="court-title-block">
                            <p class="detail-eyebrow">PADDLE PETAL COURTS</p>
                            <h1><?php echo $courtname; ?></h1>
                        </section>

                        <p class="detail-rate">
                            <strong>&#8369;<?php echo $court['price']; ?></strong>
                            <small>/ hr</small>
                        </p>
                    </header>

                    <p class="detail-location">
                        <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                        <?php echo $city; ?>
                    </p>

                    <p class="detail-description">
                        Hosted by
                        <strong><?php echo $hostName; ?></strong>.
                        Choose one available hour to see the current schedule.
                    </p>

                    <ul class="court-detail-facts">
                        <li>
                            <i class="fa-solid fa-table-cells" aria-hidden="true"></i>
                            1 slot per hour
                        </li>
                        <li>
                            <i class="fa-solid fa-clock" aria-hidden="true"></i>
                            <?php
                            if ($hoursNotSet == 1) {
                                echo "Operating hours not set";
                            } else if ($hoursInvalid == 1) {
                                echo "Saved hours need correction";
                            } else {
                                echo $court['OPENTEXT'] . "&ndash;" . $court['CLOSETEXT'];
                            }
                            ?>
                        </li>
                    </ul>

                    <section class="detail-schedule" id="available-schedule">
                        <h2>Available schedule</h2>
                        <p>Choose one available time. Each booking reserves one court for one hour.</p>

                        <?php if ($hoursNotSet == 1) { ?>
                            <p class="alert alert-warning" role="status">
                                This court has no operating hours saved yet. Ask the host to add its opening and closing times.
                            </p>
                        <?php } else if ($hoursInvalid == 1) { ?>
                            <p class="alert alert-warning" role="status">
                                This court's saved operating hours are invalid. Ask the host to correct them before booking.
                            </p>
                        <?php } ?>

                        <form class="detail-date-form" id="court-date-form" action="court-details.php#available-schedule" method="POST">
                            <?php echo $hidden; ?>
                            <input type="hidden" name="courtname" value="<?php echo $courtname; ?>">
                            <input type="hidden" name="city" value="<?php echo $city; ?>">

                            <label for="court-booking-date">
                                Booking date
                                <input
                                    id="court-booking-date"
                                    name="bookingdate"
                                    type="date"
                                    min="<?php echo $today; ?>"
                                    value="<?php echo $bookingdate; ?>"
                                    required
                                >
                            </label>
                            <span class="date-update-note">Changing the date refreshes available hours.</span>
                        </form>

                        <form class="detail-booking-form" action="booking.php" method="POST">
                            <?php echo $hidden; ?>
                            <input type="hidden" name="bookingtype" value="court">
                            <input type="hidden" name="courtname" value="<?php echo $courtname; ?>">
                            <input type="hidden" name="city" value="<?php echo $city; ?>">
                            <input type="hidden" name="bookingdate" value="<?php echo $bookingdate; ?>">

                            <label for="bookingtime">
                                Select one available hour on
                                <strong><?php echo $bookingdate; ?></strong>

                                <select id="bookingtime" name="bookingtime" required>
                                    <option value="">Choose an available hour</option>
                                    <?php echo $timeOptions; ?>
                                </select>
                            </label>

                            <button class="detail-book-button" type="submit" <?php if ($hasBookableTime == 0) { echo "disabled"; } ?>>
                                Book one hour
                                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                            </button>
                        </form>

                        <?php if ($hoursNotSet == 0 && $hoursInvalid == 0 && $hasBookableTime == 0) { ?>
                            <p class="alert alert-info mt-3" role="status">
                                There are no bookable hours for this date.
                            </p>
                        <?php } ?>
                    </section>
                </article>
            </section>
        </section>
    </main>

    <footer class="court-footer">
        <p>&copy; 2026 Paddle Petal. All rights reserved.</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>

    <script>
        document.getElementById("court-booking-date").addEventListener("change", function() {
            document.getElementById("court-date-form").submit();
        });
    </script>
</body>
</html>
