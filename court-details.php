<?php
// Starts the player's session and checks access to this page.
session_start();

/*
 * Escapes text before placing it into an SQL Server string literal.
 * This version does not use question-mark SQL parameters.
 */
function sqlLiteralText($value)
{
    if ($value === null) {
        return "NULL";
    }

    $value = str_replace("\0", "", (string)$value);
    return "N'" . str_replace("'", "''", $value) . "'";
}

if (!isset($_SESSION['accountrole'])) {
    header("Location: login.html");
    exit;
}

if (strtolower($_SESSION['accountrole']) != "player") {
    header("Location: login.html");
    exit;
}

date_default_timezone_set("Asia/Manila");

$firstname = $_SESSION['firstname'] ?? "";
$lastname = $_SESSION['lastname'] ?? "";
$courtname = trim($_GET['courtname'] ?? "");
$city = trim($_GET['city'] ?? "");
$today = date("Y-m-d");
$selectedDate = trim($_GET['bookingdate'] ?? $today);
$timezone = new DateTimeZone("Asia/Manila");

// Validates the selected date and prevents past-date availability searches.
$selectedDateObject = DateTime::createFromFormat("!Y-m-d", $selectedDate, $timezone);

if (
    $selectedDateObject == false ||
    $selectedDateObject->format("Y-m-d") != $selectedDate ||
    $selectedDate < $today
) {
    $selectedDate = $today;
}

if ($courtname == "") {
    header("Location: court.php");
    exit;
}

// Connects to the Paddle Petal database.
$serverName = "BRANIA\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "PADDLE PETAL",
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);

if ($conn == false) {
    die("The court schedule could not be loaded. Check the database connection.");
}

// Loads the court, its owner name, and its saved operating hours.
$courtSQL = "SELECT TOP 1
                    c.courtname,
                    c.city,
                    c.price,
                    c.image_path,
                    c.HostEmail,
                    COALESCE(
                        NULLIF(
                            LTRIM(RTRIM(ISNULL(u.firstname, '') + ' ' + ISNULL(u.lastname, ''))),
                            ''
                        ),
                        NULLIF(LTRIM(RTRIM(c.HostEmail)), ''),
                        'Court host'
                    ) AS HostName,
                    CONVERT(VARCHAR(5), c.opening_time, 108) AS opening_time_text,
                    CONVERT(VARCHAR(5), c.closing_time, 108) AS closing_time_text
             FROM dbo.Courts AS c
             LEFT JOIN dbo.Users AS u
                ON LOWER(LTRIM(RTRIM(u.playeremail))) =
                   LOWER(LTRIM(RTRIM(c.HostEmail)))
             WHERE c.courtname = " . sqlLiteralText($courtname) . "
               AND c.availability = 'Available'";

if ($city != "") {
    $courtSQL .= " AND c.city = " . sqlLiteralText($city);
}

$courtResult = sqlsrv_query($conn, $courtSQL);

if ($courtResult == false) {
    die("The selected court could not be loaded.");
}

$court = sqlsrv_fetch_array($courtResult, SQLSRV_FETCH_ASSOC);

if (!is_array($court)) {
    header("Location: court.php");
    exit;
}

$courtname = $court['courtname'];
$city = $court['city'];
$hostName = $court['HostName'];

// Each court time is one bookable slot lasting exactly one hour.
$slotCapacity = 1;

// Uses only hours saved for this court; missing or invalid hours produce no time options.
$openingTime = trim((string)($court['opening_time_text'] ?? ""));
$closingTime = trim((string)($court['closing_time_text'] ?? ""));
$hoursNotSet = false;
$hoursInvalid = false;
$openTimeObject = false;
$closeTimeObject = false;

if ($openingTime == "" || $closingTime == "") {
    $hoursNotSet = true;
} else {
    $openTimeObject = DateTime::createFromFormat("!H:i", $openingTime, $timezone);
    $closeTimeObject = DateTime::createFromFormat("!H:i", $closingTime, $timezone);

    if (
        $openTimeObject == false ||
        $closeTimeObject == false ||
        $closeTimeObject <= $openTimeObject
    ) {
        $hoursInvalid = true;
    }
}

// Loads the number of active bookings for each start time on the selected date.
$bookedByTime = array();

$bookedSQL = "SELECT CONVERT(VARCHAR(5), StartTime, 108) AS StartTimeText,
                     COUNT(*) AS BookedCount
              FROM dbo.CourtBookings
              WHERE CourtName = " . sqlLiteralText($courtname) . "
                AND City = " . sqlLiteralText($city) . "
                AND BookingDate = " . sqlLiteralText($selectedDate) . "
                AND BookingStatus <> 'Cancelled'
              GROUP BY StartTime";

$bookedResult = sqlsrv_query($conn, $bookedSQL);

if ($bookedResult == false) {
    die("The court bookings could not be loaded.");
}

while ($booking = sqlsrv_fetch_array($bookedResult, SQLSRV_FETCH_ASSOC)) {
    $bookedTime = substr($booking['StartTimeText'], 0, 5);
    $bookedByTime[$bookedTime] = intval($booking['BookedCount']);
}

// Loads maintenance and other unavailable periods for this court and date.
$blockedTimes = array();

$blockedSQL = "SELECT CONVERT(VARCHAR(5), StartTime, 108) AS BlockStart,
                      CONVERT(VARCHAR(5), EndTime, 108) AS BlockEnd
               FROM dbo.CourtUnavailableHours
               WHERE CourtName = " . sqlLiteralText($courtname) . "
                 AND City = " . sqlLiteralText($city) . "
                 AND BlockDate = " . sqlLiteralText($selectedDate);

$blockedResult = sqlsrv_query($conn, $blockedSQL);

if ($blockedResult == false) {
    die("The court closures could not be loaded.");
}

while ($block = sqlsrv_fetch_array($blockedResult, SQLSRV_FETCH_ASSOC)) {
    $blockedTimes[] = array(
        "start" => substr($block['BlockStart'], 0, 5),
        "end" => substr($block['BlockEnd'], 0, 5)
    );
}

// Builds one-hour options from the court's saved hours for the selected date.
$availableTimes = array();
$currentDateTime = new DateTime("now", $timezone);

if ($hoursNotSet == false && $hoursInvalid == false) {
    $slotStart = clone $openTimeObject;

    while ($slotStart < $closeTimeObject) {
        $slotEnd = clone $slotStart;
        $slotEnd->modify("+1 hour");

        if ($slotEnd > $closeTimeObject) {
            break;
        }

        $startText = $slotStart->format("H:i");
        $endText = $slotEnd->format("H:i");

        // Only one reservation can be made for each one-hour time.
        $bookedCount = $bookedByTime[$startText] ?? 0;
        $remainingSlots = max(0, $slotCapacity - $bookedCount);
        $isBlocked = false;

        foreach ($blockedTimes as $blockedTime) {
            if ($startText < $blockedTime["end"] && $endText > $blockedTime["start"]) {
                $isBlocked = true;
                break;
            }
        }

        $slotDateTime = DateTime::createFromFormat(
            "!Y-m-d H:i",
            $selectedDate . " " . $startText,
            $timezone
        );

        $isPast = false;

        if ($slotDateTime != false && $slotDateTime <= $currentDateTime) {
            $isPast = true;
        }

        $availableTimes[] = array(
            "time" => $startText,
            "end" => $endText,
            "remaining" => $remainingSlots,
            "blocked" => $isBlocked,
            "past" => $isPast
        );

        $slotStart->modify("+1 hour");
    }
}

$hasBookableTime = false;

foreach ($availableTimes as $timeOption) {
    if (
        $timeOption["remaining"] > 0 &&
        $timeOption["blocked"] == false &&
        $timeOption["past"] == false
    ) {
        $hasBookableTime = true;
        break;
    }
}

sqlsrv_close($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($courtname, ENT_QUOTES, 'UTF-8'); ?> | Paddle Petal</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@500;600;700;800;900&family=Quicksand:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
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
                <a class="nav-link active" href="court.php#courts" aria-current="page">Book a court</a>
                <a class="nav-link" href="openplay.php">Open play</a>
            </nav>

            <section class="account-controls">
                <a class="profile-display text-decoration-none" href="profile.php" aria-label="Open and edit your profile">
                    <strong class="profile-icon" aria-hidden="true">
                        <i class="fa-regular fa-user"></i>
                    </strong>
                    <p class="profile-name">
                        <?php echo htmlspecialchars(trim($firstname . " " . $lastname), ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                </a>
            </section>
        </section>
    </header>

    <main>
        <section class="court-detail-section">
            <a class="back-to-courts" href="court.php#courts">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                Back to courts
            </a>

            <section class="court-detail-layout">
                <figure class="court-detail-photo">
                    <img
                        src="<?php echo htmlspecialchars($court['image_path'], ENT_QUOTES, 'UTF-8'); ?>"
                        alt="<?php echo htmlspecialchars($courtname, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </figure>

                <article class="court-detail-information">
                    <header class="court-detail-header">
                        <section class="court-title-block">
                            <p class="detail-eyebrow">PADDLE PETAL COURTS</p>
                            <h1><?php echo htmlspecialchars($courtname, ENT_QUOTES, 'UTF-8'); ?></h1>
                        </section>

                        <p class="detail-rate">
                            <strong>₱<?php echo htmlspecialchars($court['price'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            <small>/ hr</small>
                        </p>
                    </header>

                    <p class="detail-location">
                        <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
                        <?php echo htmlspecialchars($city, ENT_QUOTES, 'UTF-8'); ?>
                    </p>

                    <p class="detail-description">
                        Hosted by
                        <strong><?php echo htmlspecialchars($hostName, ENT_QUOTES, 'UTF-8'); ?></strong>.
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
                            if ($hoursNotSet) {
                                echo "Operating hours not set";
                            } elseif ($hoursInvalid) {
                                echo "Saved hours need correction";
                            } else {
                                echo htmlspecialchars($openingTime, ENT_QUOTES, 'UTF-8')
                                    . "–"
                                    . htmlspecialchars($closingTime, ENT_QUOTES, 'UTF-8');
                            }
                            ?>
                        </li>
                    </ul>

                    <section class="detail-schedule" id="available-schedule">
                        <h2>Available schedule</h2>
                        <p>Choose one available time. Each booking reserves one court for one hour.</p>

                        <?php if ($hoursNotSet) { ?>
                            <p class="alert alert-warning" role="status">
                                This court has no operating hours saved yet. Ask the host to add its opening and closing times.
                            </p>
                        <?php } elseif ($hoursInvalid) { ?>
                            <p class="alert alert-warning" role="status">
                                This court's saved operating hours are invalid. Ask the host to correct them before booking.
                            </p>
                        <?php } ?>

                        <form class="detail-date-form" id="court-date-form" action="court-details.php" method="GET">
                            <input type="hidden" name="courtname" value="<?php echo htmlspecialchars($courtname, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="city" value="<?php echo htmlspecialchars($city, ENT_QUOTES, 'UTF-8'); ?>">

                            <label for="court-booking-date">
                                Booking date
                                <input
                                    id="court-booking-date"
                                    name="bookingdate"
                                    type="date"
                                    min="<?php echo htmlspecialchars($today, ENT_QUOTES, 'UTF-8'); ?>"
                                    value="<?php echo htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8'); ?>"
                                    required
                                >
                            </label>
                            <span class="date-update-note">Changing the date refreshes available hours.</span>
                        </form>

                        <form class="detail-booking-form" action="booking.php" method="POST">
                            <input type="hidden" name="bookingtype" value="court">
                            <input type="hidden" name="courtname" value="<?php echo htmlspecialchars($courtname, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="city" value="<?php echo htmlspecialchars($city, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="bookingdate" value="<?php echo htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8'); ?>">

                            <label for="bookingtime">
                                Select one available hour on
                                <strong><?php echo htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8'); ?></strong>

                                <select id="bookingtime" name="bookingtime" required>
                                    <option value="">Choose an available hour</option>

                                    <?php foreach ($availableTimes as $timeOption) { ?>
                                        <?php
                                        $slotTimeObject = DateTime::createFromFormat(
                                            "!H:i",
                                            $timeOption["time"],
                                            $timezone
                                        );

                                        $slotEndObject = DateTime::createFromFormat(
                                            "!H:i",
                                            $timeOption["end"],
                                            $timezone
                                        );

                                        $timeText = $slotTimeObject
                                            ? $slotTimeObject->format("g:i A")
                                            : $timeOption["time"];

                                        $endTimeText = $slotEndObject
                                            ? $slotEndObject->format("g:i A")
                                            : $timeOption["end"];
                                        ?>

                                        <?php if ($timeOption["blocked"]) { ?>
                                            <option value="" disabled>
                                                <?php echo htmlspecialchars($timeText . "–" . $endTimeText . " — Blocked by host", ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php } elseif ($timeOption["past"]) { ?>
                                            <option value="" disabled>
                                                <?php echo htmlspecialchars($timeText . "–" . $endTimeText . " — Past time", ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php } elseif ($timeOption["remaining"] < 1) { ?>
                                            <option value="" disabled>
                                                <?php echo htmlspecialchars($timeText . "–" . $endTimeText . " — Already booked", ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php } else { ?>
                                            <option value="<?php echo htmlspecialchars($timeOption["time"], ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo htmlspecialchars($timeText . "–" . $endTimeText . " — 1 slot", ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php } ?>
                                    <?php } ?>
                                </select>
                            </label>

                            <button class="detail-book-button" type="submit" <?php if ($hasBookableTime == false) { echo "disabled"; } ?>>
                                Book one hour
                                <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                            </button>
                        </form>

                        <?php if ($hoursNotSet == false && $hoursInvalid == false && $hasBookableTime == false) { ?>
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
        <p>© 2026 Paddle Petal. All rights reserved.</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>

    <script>
        // Refreshes the schedule after the player selects a different date.
        document.getElementById("court-booking-date").addEventListener("change", function() {
            document.getElementById("court-date-form").submit();
        });
    </script>
</body>
</html>