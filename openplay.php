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
$searchsessions = "";
if ($_POST) {
    $loginemail = $_POST['loginemail'];
    $loginpassword = $_POST['loginpassword'];
    $searchsessions = $_POST['searchsessions'];
}

$hidden = '<input type="hidden" name="loginemail" value="' . $loginemail . '">
           <input type="hidden" name="loginpassword" value="' . $loginpassword . '">';

$sqlLogin = "SELECT * FROM dbo.Users WHERE playeremail = '$loginemail' AND playerpassword = '$loginpassword'";
$ansLogin = sqlsrv_query($conn, $sqlLogin);
$user = sqlsrv_fetch_array($ansLogin);

$accountRole = "";
$playerName = "";
if ($user != null) {
    $accountRole = strtolower($user['accountrole']);
    $playerName = $user['firstname'] . " " . $user['lastname'];
}

$sqlToday = "SELECT CONVERT(VARCHAR(10), GETDATE(), 23) AS TODAY";
$ansToday = sqlsrv_query($conn, $sqlToday);
$TodayArray = sqlsrv_fetch_array($ansToday);
$today = $TodayArray['TODAY'];

$sql = "SELECT *,
               CONVERT(VARCHAR(10), PlayDate, 23) AS PlayDateText,
               DATENAME(WEEKDAY, PlayDate) AS DayName,
               DATENAME(MONTH, PlayDate) AS MonthName,
               DAY(PlayDate) AS DayNumber,
               YEAR(PlayDate) AS YearNumber,
               DATEPART(HOUR, StartTime) AS StartHour,
               DATEPART(MINUTE, StartTime) AS StartMinute,
               DATEPART(HOUR, EndTime) AS EndHour,
               DATEPART(MINUTE, EndTime) AS EndMinute
        FROM dbo.HostOpenPlaySessions
        WHERE IsActive = 1
          AND PlayDate >= '$today'
          AND (SessionName LIKE '%$searchsessions%'
               OR CourtName LIKE '%$searchsessions%'
               OR City LIKE '%$searchsessions%'
               OR CONVERT(VARCHAR(10), PlayDate, 23) LIKE '%$searchsessions%')
        ORDER BY PlayDate, City, StartTime";
$result = sqlsrv_query($conn, $sql);
if ($result == false) {
    die(print_r(sqlsrv_errors(), true));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paddle Petal | Open Play</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@500;600;700;800;900&family=Quicksand:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="forms.css">
    <link rel="stylesheet" href="court.css">
    <link rel="stylesheet" href="openplay.css">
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
                    <button class="nav-link active link-button" type="submit" aria-current="page">Open play</button>
                </form>
            </nav>

            <section class="account-controls">
                <?php if ($accountRole == "player") { ?>
                    <form class="link-form" action="profile.php" method="POST">
                        <?php echo $hidden; ?>
                        <button class="profile-display text-decoration-none link-button" type="submit" aria-label="Open and edit your profile">
                            <strong class="profile-icon" aria-hidden="true">
                                <i class="fa-regular fa-user"></i>
                            </strong>
                            <p class="profile-name"><?php echo $playerName; ?></p>
                        </button>
                    </form>
                    <a class="btn btn-outline-primary btn-sm" href="logout.php">Log out</a>
                <?php } else if ($accountRole == "host") { ?>
                    <form class="link-form" action="manager.php" method="POST">
                        <?php echo $hidden; ?>
                        <input type="hidden" name="manager_action" value="">
                        <button class="btn btn-outline-primary btn-sm" type="submit">Host dashboard</button>
                    </form>
                    <a class="btn btn-outline-primary btn-sm" href="logout.php">Log out</a>
                <?php } else { ?>
                    <a class="btn btn-outline-primary btn-sm" href="login.html">Log in</a>
                    <a class="btn btn-primary btn-sm" href="signup.html">Sign up</a>
                <?php } ?>
            </section>
        </section>
    </header>

    <main>
        <section class="open-play-section">
            <header class="open-play-heading">
                <p class="eyebrow">PLAY TOGETHER</p>
                <h1>Open play sessions</h1>
                <p>Find a game and meet other pickleball players.</p>
            </header>

            <form class="court-search open-play-search" action="openplay.php" method="POST" role="search">
                <?php echo $hidden; ?>
                <i class="fa-solid fa-magnifying-glass search-location-icon" aria-hidden="true"></i>
                <input
                    id="open-play-search"
                    name="searchsessions"
                    type="search"
                    value="<?php echo $searchsessions; ?>"
                    placeholder="Search by session, venue, city, or date (YYYY-MM-DD)"
                    aria-label="Search open-play sessions by session, venue, city, or date"
                >
                <button type="submit" class="search-button" aria-label="Search open play">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                </button>
            </form>

            <?php
            $sessionsfound = 0;
            $lastdate = "";

            while ($session = sqlsrv_fetch_array($result)) {
                $sessionsfound = $sessionsfound + 1;
                $sessionID = $session['SessionID'];
                $playDateText = $session['PlayDateText'];

                if ($playDateText != $lastdate) {
                    if ($lastdate != "") {
                        echo '</section></section>';
                    }
                    $playDateHeading = $session['DayName'] . ", " . $session['MonthName'] . " " . $session['DayNumber'] . ", " . $session['YearNumber'];
                    echo '<section class="open-play-date-group mb-5">
                            <header class="open-play-date-heading">
                                <h2 class="h4 mb-3">' . $playDateHeading . '</h2>
                            </header>
                            <section class="open-play-grid" aria-label="Open-play sessions on ' . $playDateHeading . '">';
                    $lastdate = $playDateText;
                }

                $hostemail = $session['HostEmail'];
                $sqlHost = "SELECT firstname, lastname FROM dbo.Users WHERE playeremail = '$hostemail'";
                $ansHost = sqlsrv_query($conn, $sqlHost);
                $HOST = sqlsrv_fetch_array($ansHost);
                $hostName = "Session host";
                if ($HOST != null) {
                    $hostName = $HOST['firstname'] . " " . $HOST['lastname'];
                }

                $sqlBooked = "SELECT COUNT(OpenPlayBookingID) AS booked FROM dbo.OpenPlayBookings
                              WHERE SessionID = '$sessionID' AND BookingStatus = 'Confirmed'";
                $ansBooked = sqlsrv_query($conn, $sqlBooked);
                $BookedArray = sqlsrv_fetch_array($ansBooked);
                $bookedSlots = $BookedArray['booked'];
                $playerCapacity = $session['PlayerCapacity'];
                $availableSlots = $playerCapacity - $bookedSlots;
                if ($availableSlots < 0) {
                    $availableSlots = 0;
                }

                $sqlRoster = "SELECT PlayerEmail, PlayerName, COUNT(OpenPlayBookingID) AS slots
                              FROM dbo.OpenPlayBookings
                              WHERE SessionID = '$sessionID' AND BookingStatus = 'Confirmed'
                              GROUP BY PlayerEmail, PlayerName
                              ORDER BY PlayerName";
                $ansRoster = sqlsrv_query($conn, $sqlRoster);
                $rosterText = "";
                $playerReservedSlots = 0;
                while ($ROSTER = sqlsrv_fetch_array($ansRoster)) {
                    $rosterName = $ROSTER['PlayerName'];
                    if ($ROSTER['slots'] > 1) {
                        $rosterName = $rosterName . " (" . $ROSTER['slots'] . " slots)";
                    }
                    if ($rosterText == "") {
                        $rosterText = $rosterName;
                    } else {
                        $rosterText = $rosterText . ", " . $rosterName;
                    }
                    if (strtolower($ROSTER['PlayerEmail']) == strtolower($loginemail)) {
                        $playerReservedSlots = $ROSTER['slots'];
                    }
                }
                if ($rosterText == "") {
                    $rosterText = "No players yet";
                }

                $sessionImage = $session['ImagePath'];
                if ($sessionImage == null || $sessionImage == "") {
                    $sessionImage = "images/pickle211.jpeg";
                }

                $startMinute = $session['StartMinute'];
                if ($startMinute < 10) {
                    $startMinute = "0" . $startMinute;
                }
                $startHour = $session['StartHour'];
                $startAmPm = "AM";
                if ($startHour >= 12) {
                    $startAmPm = "PM";
                }
                if ($startHour > 12) {
                    $startHour = $startHour - 12;
                }
                if ($startHour == 0) {
                    $startHour = 12;
                }
                $endMinute = $session['EndMinute'];
                if ($endMinute < 10) {
                    $endMinute = "0" . $endMinute;
                }
                $endHour = $session['EndHour'];
                $endAmPm = "AM";
                if ($endHour >= 12) {
                    $endAmPm = "PM";
                }
                if ($endHour > 12) {
                    $endHour = $endHour - 12;
                }
                if ($endHour == 0) {
                    $endHour = 12;
                }
                $timeLabel = $startHour . ":" . $startMinute . " " . $startAmPm . "&ndash;" . $endHour . ":" . $endMinute . " " . $endAmPm;

                if ($accountRole == "host") {
                    $action = '';
                } else if ($accountRole != "player") {
                    $action = '<a class="join-game-button" href="login.html">Log in to join</a>';
                } else if ($playerReservedSlots > 0) {
                    $slotword = "slots";
                    if ($playerReservedSlots == 1) {
                        $slotword = "slot";
                    }
                    $action = '<p class="session-level"><strong>You have reserved ' . $playerReservedSlots . ' ' . $slotword . '.</strong></p>
                        <form class="open-play-booking-form" action="booking.php" method="POST">
                            ' . $hidden . '
                            <input type="hidden" name="bookingtype" value="leave_openplay">
                            <input type="hidden" name="session_id" value="' . $sessionID . '">
                            <button class="join-game-button" type="submit">Leave session</button>
                        </form>';
                } else if ($availableSlots > 0) {
                    $slotOptions = "";
                    $slotNumber = 1;
                    while ($slotNumber <= $availableSlots) {
                        $slotword = "slots";
                        if ($slotNumber == 1) {
                            $slotword = "slot";
                        }
                        $slotOptions = $slotOptions . '<option value="' . $slotNumber . '">' . $slotNumber . ' ' . $slotword . '</option>';
                        $slotNumber = $slotNumber + 1;
                    }
                    $action = '<form class="open-play-booking-form" action="booking.php" method="POST">
                            ' . $hidden . '
                            <input type="hidden" name="bookingtype" value="openplay">
                            <input type="hidden" name="session_id" value="' . $sessionID . '">
                            <label for="slots-' . $sessionID . '">
                                Number of slots to reserve
                                <select id="slots-' . $sessionID . '" name="slots_to_book" required>' . $slotOptions . '</select>
                            </label>
                            <button class="join-game-button" type="submit">Join Game</button>
                        </form>';
                } else {
                    $action = '<p class="session-level"><strong>This session is full.</strong></p>';
                }

                echo '<article class="open-play-card">
                        <figure class="open-play-image mb-0">
                            <img src="' . $sessionImage . '" alt="Open-play session at ' . $session['CourtName'] . '">
                        </figure>

                        <section class="open-play-card-content">
                            <h2>' . $session['SessionName'] . '</h2>
                            <p class="session-level">' . $session['CourtName'] . ' &middot; ' . $session['City'] . '</p>
                            <p class="session-level">Hosted by <strong>' . $hostName . '</strong></p>
                            <p class="session-details">
                                <strong>' . $timeLabel . '</strong>
                                <strong>&#8369;' . $session['Fee'] . ' per player</strong>
                            </p>
                            <p class="session-level"><strong>Slots available:</strong> ' . $availableSlots . ' of ' . $playerCapacity . '</p>
                            <p class="session-level"><strong>Players joined:</strong> ' . $rosterText . '</p>
                            ' . $action . '
                        </section>
                    </article>';
            }

            if ($lastdate != "") {
                echo '</section></section>';
            }
            if ($sessionsfound == 0) {
                if ($searchsessions != "") {
                    echo '<p class="open-play-no-results" aria-live="polite">No upcoming sessions matched your search.</p>';
                } else {
                    echo '<p class="open-play-no-results" aria-live="polite">No upcoming sessions have been posted yet.</p>';
                }
            }
            ?>
        </section>
    </main>

    <footer class="court-footer">
        <p>&copy; 2026 Paddle Petal. All rights reserved.</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>
