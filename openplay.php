<?php
// Start the session and prevent the browser from showing cached account controls.
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// Escapes text before it is placed inside a SQL Server string literal.
function openPlaySqlText($value)
{
    $value = str_replace("\0", "", (string)$value);
    return "N'" . str_replace("'", "''", $value) . "'";
}

$accountRole = strtolower(trim($_SESSION["accountrole"] ?? ""));
$firstname = $_SESSION["firstname"] ?? "";
$lastname = $_SESSION["lastname"] ?? "";
$playerName = trim($firstname . " " . $lastname);
$publicBrowse = (($_GET["view"] ?? "") === "public");

$playerEmail = "";

if ($accountRole === "player") {
    $playerEmail = trim($_SESSION["playeremail"] ?? "");
}

date_default_timezone_set("Asia/Manila");

$searchTerm = trim($_GET["searchsessions"] ?? "");

if (strlen($searchTerm) > 100) {
    $searchTerm = substr($searchTerm, 0, 100);
}

// Connect to the Paddle Petal database.
$serverName = "BRANIA\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "PADDLE PETAL",
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);

if ($conn === false) {
    die("Open-play sessions could not be loaded. Check the database connection.");
}

$sessionGroups = [];
$sessionRosters = [];
$sessionsError = false;
$rosterError = false;
$today = date("Y-m-d");
$searchPattern = "%" . $searchTerm . "%";

// Load upcoming active sessions and the name of the host who owns each session.
// Search accepts a session name, court, city, or ISO date.
$sessionsSQL = "SELECT
                    s.SessionID,
                    s.SessionName,
                    s.CourtName,
                    s.City,
                    s.HostEmail,
                    COALESCE(
                        NULLIF(
                            LTRIM(RTRIM(ISNULL(u.firstname, '') + ' ' + ISNULL(u.lastname, ''))),
                            ''
                        ),
                        NULLIF(LTRIM(RTRIM(s.HostEmail)), ''),
                        'Session host'
                    ) AS HostName,
                    CONVERT(VARCHAR(10), s.PlayDate, 23) AS PlayDateText,
                    CONVERT(VARCHAR(5), s.StartTime, 108) AS StartTimeText,
                    CONVERT(VARCHAR(5), s.EndTime, 108) AS EndTimeText,
                    s.Fee,
                    s.PlayerCapacity,
                    COALESCE(s.ImagePath, '') AS ImagePath,
                    (
                        SELECT COUNT(*)
                        FROM dbo.OpenPlayBookings AS b
                        WHERE b.SessionID = s.SessionID
                          AND b.BookingStatus <> 'Cancelled'
                    ) AS BookedSlots
                FROM dbo.HostOpenPlaySessions AS s
                LEFT JOIN dbo.Users AS u
                    ON LOWER(LTRIM(RTRIM(u.playeremail))) =
                       LOWER(LTRIM(RTRIM(s.HostEmail)))
                WHERE s.IsActive = 1
                  AND s.PlayDate >= CAST(" . openPlaySqlText($today) . " AS date)
                  AND (
                        s.SessionName LIKE " . openPlaySqlText($searchPattern) . "
                        OR s.CourtName LIKE " . openPlaySqlText($searchPattern) . "
                        OR s.City LIKE " . openPlaySqlText($searchPattern) . "
                        OR CONVERT(VARCHAR(10), s.PlayDate, 23) LIKE " . openPlaySqlText($searchPattern) . "
                  )
                ORDER BY s.PlayDate ASC, s.City ASC, s.StartTime ASC";

$sessionsResult = sqlsrv_query($conn, $sessionsSQL);

if ($sessionsResult === false) {
    $sessionsError = true;
} else {
    while ($session = sqlsrv_fetch_array($sessionsResult, SQLSRV_FETCH_ASSOC)) {
        $playDateText = trim((string)$session["PlayDateText"]);

        if (!isset($sessionGroups[$playDateText])) {
            $sessionGroups[$playDateText] = [];
        }

        $sessionGroups[$playDateText][] = $session;
    }
}

// Load player names and reserved-slot counts for each session.
if (!$sessionsError && count($sessionGroups) > 0) {
    $rosterSQL = "SELECT SessionID, PlayerEmail, PlayerName, COUNT(*) AS ReservedSlots
                  FROM dbo.OpenPlayBookings
                  WHERE SessionID IS NOT NULL
                    AND BookingStatus <> 'Cancelled'
                  GROUP BY SessionID, PlayerEmail, PlayerName
                  ORDER BY PlayerName";

    $rosterResult = sqlsrv_query($conn, $rosterSQL);

    if ($rosterResult === false) {
        $rosterError = true;
    } else {
        while ($rosterRow = sqlsrv_fetch_array($rosterResult, SQLSRV_FETCH_ASSOC)) {
            $sessionID = (int)$rosterRow["SessionID"];

            if (!isset($sessionRosters[$sessionID])) {
                $sessionRosters[$sessionID] = [];
            }

            $sessionRosters[$sessionID][] = [
                "email" => trim((string)$rosterRow["PlayerEmail"]),
                "name" => trim((string)$rosterRow["PlayerName"]),
                "slots" => (int)$rosterRow["ReservedSlots"]
            ];
        }
    }
}

sqlsrv_close($conn);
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
                <a
                    class="nav-link"
                    href="<?php echo $publicBrowse ? "court.php?view=public#courts" : "court.php#courts"; ?>"
                >Book a court</a>
                <a
                    class="nav-link active"
                    href="<?php echo $publicBrowse ? "openplay.php?view=public" : "openplay.php"; ?>"
                    aria-current="page"
                >Open play</a>
            </nav>

            <section class="account-controls">
                <?php if (!$publicBrowse && $accountRole === "player") { ?>
                    <a class="profile-display text-decoration-none" href="profile.php" aria-label="Open and edit your profile">
                        <strong class="profile-icon" aria-hidden="true">
                            <i class="fa-regular fa-user"></i>
                        </strong>
                        <p class="profile-name">
                            <?php echo htmlspecialchars($playerName, ENT_QUOTES, "UTF-8"); ?>
                        </p>
                    </a>
                    <a class="btn btn-outline-primary btn-sm" href="logout.php">Log out</a>
                <?php } elseif (!$publicBrowse && $accountRole === "host") { ?>
                    <a class="btn btn-outline-primary btn-sm" href="manager.php">Host dashboard</a>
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

            <form
                class="court-search open-play-search"
                action="<?php echo $publicBrowse ? "openplay.php?view=public" : "openplay.php"; ?>"
                method="GET"
                role="search"
            >
                <?php if ($publicBrowse) { ?>
                    <input type="hidden" name="view" value="public">
                <?php } ?>

                <i class="fa-solid fa-magnifying-glass search-location-icon" aria-hidden="true"></i>
                <input
                    id="open-play-search"
                    name="searchsessions"
                    type="search"
                    value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, "UTF-8"); ?>"
                    placeholder="Search by session, venue, city, or date (YYYY-MM-DD)"
                    aria-label="Search open-play sessions by session, venue, city, or date"
                >
                <button type="submit" class="search-button" aria-label="Search open play">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                </button>
            </form>

            <?php if ($sessionsError) { ?>
                <section class="alert alert-danger" role="alert">
                    Upcoming sessions could not be loaded. Check that the OpenPlayBookings SessionID update has been run.
                </section>
            <?php } elseif (count($sessionGroups) === 0) { ?>
                <p class="open-play-no-results" aria-live="polite">
                    <?php
                    echo $searchTerm !== ""
                        ? "No upcoming sessions matched your search."
                        : "No upcoming sessions have been posted yet.";
                    ?>
                </p>
            <?php } else { ?>
                <?php foreach ($sessionGroups as $playDateText => $sessionsForDate) { ?>
                    <?php
                    $playDateObject = DateTime::createFromFormat("!Y-m-d", $playDateText);
                    $playDateHeading = $playDateObject
                        ? $playDateObject->format("l, F j, Y")
                        : $playDateText;
                    $dateHeadingId = "play-date-" . preg_replace("/[^0-9]/", "", $playDateText);
                    ?>

                    <section class="open-play-date-group mb-5" aria-labelledby="<?php echo htmlspecialchars($dateHeadingId, ENT_QUOTES, "UTF-8"); ?>">
                        <header class="open-play-date-heading">
                            <h2 class="h4 mb-3" id="<?php echo htmlspecialchars($dateHeadingId, ENT_QUOTES, "UTF-8"); ?>">
                                <?php echo htmlspecialchars($playDateHeading, ENT_QUOTES, "UTF-8"); ?>
                            </h2>
                        </header>

                        <section class="open-play-grid" aria-label="Open-play sessions on <?php echo htmlspecialchars($playDateHeading, ENT_QUOTES, "UTF-8"); ?>">
                            <?php foreach ($sessionsForDate as $session) { ?>
                                <?php
                                $sessionID = (int)$session["SessionID"];
                                $sessionName = trim((string)$session["SessionName"]);
                                $courtName = trim((string)$session["CourtName"]);
                                $city = trim((string)$session["City"]);
                                $hostName = trim((string)$session["HostName"]);
                                $playerCapacity = (int)$session["PlayerCapacity"];
                                $bookedSlots = (int)$session["BookedSlots"];
                                $availableSlots = max(0, $playerCapacity - $bookedSlots);
                                $sessionImage = trim((string)$session["ImagePath"]);

                                if ($sessionImage === "") {
                                    $sessionImage = "images/pickle211.jpeg";
                                }

                                $startTimeObject = DateTime::createFromFormat("!H:i", $session["StartTimeText"]);
                                $endTimeObject = DateTime::createFromFormat("!H:i", $session["EndTimeText"]);
                                $startTimeLabel = $startTimeObject
                                    ? $startTimeObject->format("g:i A")
                                    : $session["StartTimeText"];
                                $endTimeLabel = $endTimeObject
                                    ? $endTimeObject->format("g:i A")
                                    : $session["EndTimeText"];
                                $sessionRoster = $sessionRosters[$sessionID] ?? [];
                                $playerReservedSlots = 0;

                                if ($accountRole === "player") {
                                    foreach ($sessionRoster as $rosterPlayer) {
                                        if (strcasecmp($rosterPlayer["email"], $playerEmail) === 0) {
                                            $playerReservedSlots += (int)$rosterPlayer["slots"];
                                        }
                                    }
                                }
                                ?>

                                <article class="open-play-card">
                                    <figure class="open-play-image mb-0">
                                        <img
                                            src="<?php echo htmlspecialchars($sessionImage, ENT_QUOTES, "UTF-8"); ?>"
                                            alt="Open-play session at <?php echo htmlspecialchars($courtName, ENT_QUOTES, "UTF-8"); ?>"
                                        >
                                    </figure>

                                    <section class="open-play-card-content">
                                        <h2><?php echo htmlspecialchars($sessionName, ENT_QUOTES, "UTF-8"); ?></h2>

                                        <p class="session-level">
                                            <?php echo htmlspecialchars($courtName, ENT_QUOTES, "UTF-8"); ?> ·
                                            <?php echo htmlspecialchars($city, ENT_QUOTES, "UTF-8"); ?>
                                        </p>

                                        <p class="session-level">
                                            Hosted by
                                            <strong><?php echo htmlspecialchars($hostName, ENT_QUOTES, "UTF-8"); ?></strong>
                                        </p>

                                        <p class="session-details">
                                            <strong><?php echo htmlspecialchars($startTimeLabel, ENT_QUOTES, "UTF-8"); ?>–<?php echo htmlspecialchars($endTimeLabel, ENT_QUOTES, "UTF-8"); ?></strong>
                                            <strong>₱<?php echo number_format((float)$session["Fee"], 2); ?> per player</strong>
                                        </p>

                                        <p class="session-level">
                                            <strong>Slots available:</strong>
                                            <?php echo $availableSlots; ?> of <?php echo $playerCapacity; ?>
                                        </p>

                                        <p class="session-level">
                                            <strong>Players joined:</strong>
                                            <?php if ($rosterError) { ?>
                                                Player list is temporarily unavailable.
                                            <?php } elseif (count($sessionRoster) === 0) { ?>
                                                No players yet
                                            <?php } else { ?>
                                                <?php
                                                $rosterNames = [];

                                                foreach ($sessionRoster as $rosterPlayer) {
                                                    $rosterName = $rosterPlayer["name"];

                                                    if ((int)$rosterPlayer["slots"] > 1) {
                                                        $rosterName .= " (" . (int)$rosterPlayer["slots"] . " slots)";
                                                    }

                                                    $rosterNames[] = $rosterName;
                                                }

                                                echo htmlspecialchars(implode(", ", $rosterNames), ENT_QUOTES, "UTF-8");
                                                ?>
                                            <?php } ?>
                                        </p>

                                        <?php if ($accountRole === "host") { ?>
                                            <?php /* Hosts can view sessions, but do not get player booking controls. */ ?>
                                        <?php } elseif ($accountRole !== "player") { ?>
                                            <a class="join-game-button" href="login.html">Log in to join</a>
                                        <?php } elseif ($playerReservedSlots > 0) { ?>
                                            <p class="session-level">
                                                <strong>
                                                    You have reserved <?php echo $playerReservedSlots; ?>
                                                    <?php echo $playerReservedSlots === 1 ? "slot" : "slots"; ?>.
                                                </strong>
                                            </p>

                                            <form class="open-play-booking-form" action="booking.php" method="POST">
                                                <input type="hidden" name="bookingtype" value="leave_openplay">
                                                <input type="hidden" name="session_id" value="<?php echo $sessionID; ?>">
                                                <button class="join-game-button" type="submit">Leave session</button>
                                            </form>
                                        <?php } elseif ($availableSlots > 0) { ?>
                                            <form class="open-play-booking-form" action="booking.php" method="POST">
                                                <input type="hidden" name="bookingtype" value="openplay">
                                                <input type="hidden" name="session_id" value="<?php echo $sessionID; ?>">

                                                <label for="slots-<?php echo $sessionID; ?>">
                                                    Number of slots to reserve
                                                    <select id="slots-<?php echo $sessionID; ?>" name="slots_to_book" required>
                                                        <?php for ($slotNumber = 1; $slotNumber <= $availableSlots; $slotNumber++) { ?>
                                                            <option value="<?php echo $slotNumber; ?>">
                                                                <?php echo $slotNumber; ?>
                                                                <?php echo $slotNumber === 1 ? "slot" : "slots"; ?>
                                                            </option>
                                                        <?php } ?>
                                                    </select>
                                                </label>

                                                <button class="join-game-button" type="submit">Join Game</button>
                                            </form>
                                        <?php } else { ?>
                                            <p class="session-level"><strong>This session is full.</strong></p>
                                        <?php } ?>
                                    </section>
                                </article>
                            <?php } ?>
                        </section>
                    </section>
                <?php } ?>
            <?php } ?>
        </section>
    </main>

    <footer class="court-footer">
        <p>© 2026 Paddle Petal. All rights reserved.</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>