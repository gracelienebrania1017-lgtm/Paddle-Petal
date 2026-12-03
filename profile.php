<?php
// Starts the session and limits this page to player accounts.
session_start();

if (
    !isset($_SESSION["accountrole"]) ||
    strtolower($_SESSION["accountrole"]) !== "player"
) {
    header("Location: login.html");
    exit;
}

date_default_timezone_set("Asia/Manila");

/* Escapes text for direct SQL string queries. */
function profileSqlText($value)
{
    $value = str_replace("\0", "", (string)$value);
    return "N'" . str_replace("'", "''", $value) . "'";
}

$playerEmail = trim($_SESSION["playeremail"] ?? "");
$firstname = trim($_SESSION["firstname"] ?? "");
$lastname = trim($_SESSION["lastname"] ?? "");
$skilllevel = trim($_SESSION["skilllevel"] ?? "beginner");
$dateofbirth = trim($_SESSION["dateofbirth"] ?? "");
$contactnumber = trim($_SESSION["contactnumber"] ?? "");
$city = trim($_SESSION["city"] ?? "");
$profilepicture = trim($_SESSION["profilepicture"] ?? "");
$preferredsport = trim($_SESSION["preferredsport"] ?? "Pickleball");

$profileMessage = "";
$profileError = false;
$profileFound = false;

$serverName = "BRANIA\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "PADDLE PETAL",
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);

if ($conn === false) {
    die("The profile could not be loaded. Check the database connection.");
}

// Loads the signed-in player's saved profile.
$profileSQL = "SELECT firstname,
                      lastname,
                      skilllevel,
                      CONVERT(VARCHAR(10), dateofbirth, 23) AS dateofbirth,
                      contactnumber,
                      playeremail,
                      city,
                      profilepicture,
                      preferredsport
               FROM dbo.Users
               WHERE LOWER(LTRIM(RTRIM(playeremail))) =
                     LOWER(LTRIM(RTRIM(" . profileSqlText($playerEmail) . ")))";

$profileResult = sqlsrv_query($conn, $profileSQL);

if ($profileResult === false) {
    die("The saved player profile could not be read.");
}

$profile = sqlsrv_fetch_array($profileResult, SQLSRV_FETCH_ASSOC);

if (is_array($profile)) {
    $profileFound = true;
    $firstname = (string)$profile["firstname"];
    $lastname = (string)$profile["lastname"];
    $skilllevel = (string)$profile["skilllevel"];
    $dateofbirth = (string)($profile["dateofbirth"] ?? "");
    $contactnumber = (string)($profile["contactnumber"] ?? "");
    $city = (string)$profile["city"];
    $profilepicture = (string)($profile["profilepicture"] ?? "");
    $preferredsport = trim((string)$profile["preferredsport"]);

    if ($preferredsport === "") {
        $preferredsport = "Pickleball";
    }
}

// Saves profile fields and preserves the existing picture unless a new one is uploaded.
if (isset($_POST["saveprofile"])) {
    $firstname = trim($_POST["firstname"] ?? "");
    $lastname = trim($_POST["lastname"] ?? "");
    $skilllevel = trim($_POST["skilllevel"] ?? "");
    $dateofbirth = trim($_POST["dateofbirth"] ?? "");
    $contactnumber = trim($_POST["contactnumber"] ?? "");
    $city = trim($_POST["city"] ?? "");
    $preferredsport = "Pickleball";

    $allowedSkillLevels = ["beginner", "intermediate", "advanced"];
    $uploadMessage = "";
    $newPicturePath = "";

    if ($firstname === "" || $lastname === "") {
        $profileMessage = "Enter your first and last name.";
        $profileError = true;
    } elseif (!in_array(strtolower($skilllevel), $allowedSkillLevels, true)) {
        $profileMessage = "Choose a valid skill level.";
        $profileError = true;
    } elseif ($city === "") {
        $profileMessage = "Enter your city.";
        $profileError = true;
    } else {
        if (isset($_FILES["avatar"]) && $_FILES["avatar"]["name"] !== "") {
            $avatarFolder = __DIR__ . DIRECTORY_SEPARATOR . "images" . DIRECTORY_SEPARATOR . "avatars";
            $avatarWebFolder = "images/avatars/";

            if (!is_dir($avatarFolder) && !mkdir($avatarFolder, 0777, true)) {
                $uploadMessage = "The avatars folder could not be created.";
            }

            if ($uploadMessage === "") {
                $originalFilename = basename($_FILES["avatar"]["name"]);
                $extension = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));
                $allowedExtensions = ["jpg", "jpeg", "png", "gif"];

                if (!in_array($extension, $allowedExtensions, true)) {
                    $uploadMessage = "Choose a JPG, JPEG, PNG, or GIF image.";
                } else {
                    $safeEmail = preg_replace("/[^A-Za-z0-9_-]/", "_", $playerEmail);
                    $savedFilename = $safeEmail . "_" . time() . "." . $extension;
                    $targetPath = $avatarFolder . DIRECTORY_SEPARATOR . $savedFilename;

                    if (move_uploaded_file($_FILES["avatar"]["tmp_name"], $targetPath)) {
                        $newPicturePath = $avatarWebFolder . $savedFilename;
                        $profilepicture = $newPicturePath;
                    } else {
                        $uploadMessage = "The image could not be saved. Check the project folder permissions.";
                    }
                }
            }
        }

        if ($uploadMessage !== "") {
            $profileMessage = $uploadMessage;
            $profileError = true;
        } else {
            $dateSQLValue = $dateofbirth === ""
                ? "NULL"
                : profileSqlText($dateofbirth);

            $pictureSQLValue = $newPicturePath === ""
                ? "profilepicture"
                : profileSqlText($newPicturePath);

            $updateSQL = "UPDATE dbo.Users
                          SET firstname = " . profileSqlText($firstname) . ",
                              lastname = " . profileSqlText($lastname) . ",
                              skilllevel = " . profileSqlText($skilllevel) . ",
                              dateofbirth = " . $dateSQLValue . ",
                              contactnumber = " . profileSqlText($contactnumber) . ",
                              city = " . profileSqlText($city) . ",
                              preferredsport = " . profileSqlText($preferredsport) . ",
                              profilepicture = " . $pictureSQLValue . "
                          WHERE LOWER(LTRIM(RTRIM(playeremail))) =
                                LOWER(LTRIM(RTRIM(" . profileSqlText($playerEmail) . ")))";

            $updateResult = sqlsrv_query($conn, $updateSQL);

            if ($updateResult === false) {
                $profileMessage = "Your profile could not be saved.";
                $profileError = true;
            } else {
                $_SESSION["firstname"] = $firstname;
                $_SESSION["lastname"] = $lastname;
                $_SESSION["skilllevel"] = $skilllevel;
                $_SESSION["dateofbirth"] = $dateofbirth;
                $_SESSION["contactnumber"] = $contactnumber;
                $_SESSION["city"] = $city;
                $_SESSION["profilepicture"] = $profilepicture;
                $_SESSION["preferredsport"] = $preferredsport;

                $profileMessage = "Your profile has been saved.";
                $profileError = false;
                $profileFound = true;
            }
        }
    }
}

/* Loads the player's court bookings, including receipt details. */
$courtBookings = [];

$courtBookingsSQL = "SELECT
                         CourtBookingID AS BookingID,
                         CourtName AS PlaceName,
                         City AS Location,
                         CONVERT(VARCHAR(10), BookingDate, 23) AS PlayDate,
                         CONVERT(VARCHAR(5), StartTime, 108) AS PlayTime,
                         HourlyRate AS Price,
                         BookingStatus,
                         CONVERT(VARCHAR(23), CreatedAt, 121) AS CreatedAtText
                     FROM dbo.CourtBookings
                     WHERE LOWER(LTRIM(RTRIM(PlayerEmail))) =
                           LOWER(LTRIM(RTRIM(" . profileSqlText($playerEmail) . ")))
                     ORDER BY BookingDate DESC, StartTime DESC";

$courtBookingResult = sqlsrv_query($conn, $courtBookingsSQL);

if ($courtBookingResult === false) {
    die("Court booking history could not be loaded.");
}

while ($booking = sqlsrv_fetch_array($courtBookingResult, SQLSRV_FETCH_ASSOC)) {
    $booking["SlotsReserved"] = 1;
    $booking["BookingIDsText"] = "#" . (int)$booking["BookingID"];
    $booking["BookingType"] = "Court booking";
    $courtBookings[] = $booking;
}

/* Loads open-play bookings and joins their session details. */
$openPlayBookingRows = [];

$openPlayBookingsSQL = "SELECT
                            b.OpenPlayBookingID AS BookingID,
                            b.SessionID,
                            b.PlaceName,
                            COALESCE(s.CourtName + ', ' + s.City, '') AS Location,
                            CONVERT(VARCHAR(10), b.BookingDate, 23) AS PlayDate,
                            CONVERT(VARCHAR(5), b.StartTime, 108) AS PlayTime,
                            b.Fee AS Price,
                            b.BookingStatus,
                            CONVERT(VARCHAR(23), b.CreatedAt, 121) AS CreatedAtText
                        FROM dbo.OpenPlayBookings AS b
                        LEFT JOIN dbo.HostOpenPlaySessions AS s
                            ON s.SessionID = b.SessionID
                        WHERE LOWER(LTRIM(RTRIM(b.PlayerEmail))) =
                              LOWER(LTRIM(RTRIM(" . profileSqlText($playerEmail) . ")))
                        ORDER BY b.BookingDate DESC, b.StartTime DESC";

$openPlayBookingResult = sqlsrv_query($conn, $openPlayBookingsSQL);

if ($openPlayBookingResult === false) {
    die("Open-play booking history could not be loaded.");
}

while ($booking = sqlsrv_fetch_array($openPlayBookingResult, SQLSRV_FETCH_ASSOC)) {
    $openPlayBookingRows[] = $booking;
}

// Groups per-slot rows into one open-play reservation card.
$openPlayBookings = [];

foreach ($openPlayBookingRows as $booking) {
    $groupValues = [
        $booking["SessionID"],
        $booking["PlaceName"],
        $booking["Location"],
        $booking["PlayDate"],
        $booking["PlayTime"],
        $booking["Price"],
        $booking["BookingStatus"]
    ];

    $groupKey = md5(serialize($groupValues));

    if (!isset($openPlayBookings[$groupKey])) {
        $booking["SlotsReserved"] = 0;
        $booking["BookingIDs"] = [];
        $booking["ReceiptTimes"] = [];
        $booking["BookingType"] = "Open play";
        $openPlayBookings[$groupKey] = $booking;
    }

    $openPlayBookings[$groupKey]["SlotsReserved"]++;
    $openPlayBookings[$groupKey]["BookingIDs"][] = (int)$booking["BookingID"];
    $openPlayBookings[$groupKey]["ReceiptTimes"][] = $booking["CreatedAtText"];
}

$openPlayBookings = array_values($openPlayBookings);

foreach ($openPlayBookings as &$booking) {
    $receiptIDs = [];

    foreach ($booking["BookingIDs"] as $bookingID) {
        $receiptIDs[] = "#" . (int)$bookingID;
    }

    $booking["BookingIDsText"] = implode(", ", $receiptIDs);
    $booking["CreatedAtText"] = implode(
        "; ",
        array_unique($booking["ReceiptTimes"])
    );
}
unset($booking);

// Splits active upcoming bookings from past or cancelled activity.
$upcomingCourtBookings = [];
$upcomingOpenPlayBookings = [];
$playHistory = [];
$today = date("Y-m-d");
$currentTime = date("H:i");

foreach ($courtBookings as $booking) {
    $status = strtolower(trim((string)$booking["BookingStatus"]));

    if ($status === "cancelled") {
        $booking["BookingType"] = "Cancelled court booking";
        $playHistory[] = $booking;
    } elseif (
        $booking["PlayDate"] > $today ||
        ($booking["PlayDate"] === $today && $booking["PlayTime"] >= $currentTime)
    ) {
        $upcomingCourtBookings[] = $booking;
    } else {
        $playHistory[] = $booking;
    }
}

foreach ($openPlayBookings as $booking) {
    $status = strtolower(trim((string)$booking["BookingStatus"]));

    if ($status === "cancelled") {
        $booking["BookingType"] = "Cancelled open-play session";
        $playHistory[] = $booking;
    } elseif (
        $booking["PlayDate"] > $today ||
        ($booking["PlayDate"] === $today && $booking["PlayTime"] >= $currentTime)
    ) {
        $upcomingOpenPlayBookings[] = $booking;
    } else {
        $playHistory[] = $booking;
    }
}

$soonestFirst = function($first, $second) {
    return strcmp(
        $first["PlayDate"] . " " . $first["PlayTime"],
        $second["PlayDate"] . " " . $second["PlayTime"]
    );
};

$newestFirst = function($first, $second) {
    return strcmp(
        $second["PlayDate"] . " " . $second["PlayTime"],
        $first["PlayDate"] . " " . $first["PlayTime"]
    );
};

usort($upcomingCourtBookings, $soonestFirst);
usort($upcomingOpenPlayBookings, $soonestFirst);
usort($playHistory, $newestFirst);

sqlsrv_close($conn);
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
    <link rel="stylesheet" href="profile.css">
</head>
<body>
    <header class="profile-page-header">
        <a class="profile-brand" href="court.php">
            <img src="images/logo.png" alt="Paddle Petal logo">
            <strong>Paddle Petal</strong>
        </a>

        <a class="back-to-courts" href="court.php">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
            Back to courts
        </a>
    </header>

    <main class="profile-page">
        <?php if ($profileMessage !== "") { ?>
            <section class="alert <?php echo $profileError ? "alert-danger" : "alert-success"; ?>" role="<?php echo $profileError ? "alert" : "status"; ?>">
                <?php echo htmlspecialchars($profileMessage, ENT_QUOTES, "UTF-8"); ?>
            </section>
        <?php } ?>

        <?php if (!$profileFound && $profileMessage === "") { ?>
            <section class="alert alert-info" role="status">
                Your account is signed in, but no matching player profile was found in the Users table.
            </section>
        <?php } ?>

        <header class="profile-welcome">
            <p class="profile-eyebrow">PLAYER PROFILE</p>
            <h1>
                Hello, <?php echo htmlspecialchars($firstname, ENT_QUOTES, "UTF-8"); ?>!
            </h1>
            <p>Your pickleball profile, bookings, and play history.</p>
        </header>

        <section class="profile-layout">
            <aside class="profile-sidebar">
                <section class="profile-summary-card">
                    <figure class="profile-avatar">
                        <?php if ($profilepicture !== "") { ?>
                            <img src="<?php echo htmlspecialchars($profilepicture, ENT_QUOTES, "UTF-8"); ?>" alt="Your profile photo">
                        <?php } else { ?>
                            <i class="fa-regular fa-user" aria-hidden="true"></i>
                        <?php } ?>
                    </figure>

                    <p class="profile-eyebrow">PADDLE PETAL PLAYER</p>
                    <h2><?php echo htmlspecialchars(trim($firstname . " " . $lastname), ENT_QUOTES, "UTF-8"); ?></h2>
                    <p class="profile-email"><?php echo htmlspecialchars($playerEmail, ENT_QUOTES, "UTF-8"); ?></p>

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

                    <?php if (count($upcomingCourtBookings) > 0) { ?>
                        <?php foreach ($upcomingCourtBookings as $booking) { ?>
                            <article class="booking-card">
                                <section class="booking-card-description">
                                    <p class="booking-type">Court booking</p>
                                    <h3><?php echo htmlspecialchars($booking["PlaceName"], ENT_QUOTES, "UTF-8"); ?></h3>
                                    <p class="booking-location"><?php echo htmlspecialchars($booking["Location"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <p class="booking-location">Receipt ID: <?php echo htmlspecialchars($booking["BookingIDsText"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <p class="booking-location">Status: <?php echo htmlspecialchars($booking["BookingStatus"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <p class="booking-location">Created: <?php echo htmlspecialchars($booking["CreatedAtText"], ENT_QUOTES, "UTF-8"); ?></p>
                                </section>

                                <section class="booking-time">
                                    <p><?php echo htmlspecialchars($booking["PlayDate"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <p><?php echo htmlspecialchars($booking["PlayTime"], ENT_QUOTES, "UTF-8"); ?></p>
                                </section>

                                <p class="booking-price">₱<?php echo number_format((float)$booking["Price"], 2); ?></p>

                                <form class="cancel-booking-form" action="booking.php" method="POST" onsubmit="return confirm('Cancel this court booking?');">
                                    <input type="hidden" name="bookingtype" value="cancel_court">
                                    <input type="hidden" name="courtbookingid" value="<?php echo (int)$booking["BookingID"]; ?>">
                                    <button class="cancel-booking-button" type="submit">Cancel booking</button>
                                </form>
                            </article>
                        <?php } ?>
                    <?php } else { ?>
                        <section class="empty-state">
                            <strong class="empty-state-icon" aria-hidden="true"><i class="fa-regular fa-calendar"></i></strong>
                            <h3>No upcoming court bookings</h3>
                            <p>Your reserved court times will appear here.</p>
                        </section>
                    <?php } ?>
                </section>

                <section class="profile-content-card" id="upcoming-open-play">
                    <header class="section-heading">
                        <p class="profile-eyebrow">COMMUNITY GAMES</p>
                        <h2>Upcoming open-play sessions</h2>
                        <p>Open-play sessions you have joined.</p>
                    </header>

                    <?php if (count($upcomingOpenPlayBookings) > 0) { ?>
                        <?php foreach ($upcomingOpenPlayBookings as $booking) { ?>
                            <article class="booking-card">
                                <section class="booking-card-description">
                                    <p class="booking-type">Open play</p>
                                    <h3><?php echo htmlspecialchars($booking["PlaceName"], ENT_QUOTES, "UTF-8"); ?></h3>
                                    <p class="booking-location"><?php echo htmlspecialchars($booking["Location"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <p class="booking-location">
                                        <?php echo (int)$booking["SlotsReserved"]; ?>
                                        <?php echo (int)$booking["SlotsReserved"] === 1 ? "slot" : "slots"; ?> reserved
                                    </p>
                                    <p class="booking-location">Receipt IDs: <?php echo htmlspecialchars($booking["BookingIDsText"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <p class="booking-location">Status: <?php echo htmlspecialchars($booking["BookingStatus"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <p class="booking-location">Created: <?php echo htmlspecialchars($booking["CreatedAtText"], ENT_QUOTES, "UTF-8"); ?></p>
                                </section>

                                <section class="booking-time">
                                    <p><?php echo htmlspecialchars($booking["PlayDate"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <p><?php echo htmlspecialchars($booking["PlayTime"], ENT_QUOTES, "UTF-8"); ?></p>
                                </section>

                                <p class="booking-price">
                                    ₱<?php echo number_format((float)$booking["Price"] * (int)$booking["SlotsReserved"], 2); ?>
                                </p>

                                <?php if ((int)$booking["SessionID"] > 0) { ?>
                                    <form class="cancel-booking-form" action="booking.php" method="POST" onsubmit="return confirm('Cancel your reservation for this open-play session?');">
                                        <input type="hidden" name="bookingtype" value="leave_openplay">
                                        <input type="hidden" name="session_id" value="<?php echo (int)$booking["SessionID"]; ?>">
                                        <button class="cancel-booking-button" type="submit">Cancel reservation</button>
                                    </form>
                                <?php } ?>
                            </article>
                        <?php } ?>
                    <?php } else { ?>
                        <section class="empty-state">
                            <strong class="empty-state-icon" aria-hidden="true"><i class="fa-regular fa-calendar"></i></strong>
                            <h3>No upcoming open-play sessions</h3>
                            <p>Sessions you join will appear here.</p>
                        </section>
                    <?php } ?>
                </section>

                <section class="profile-content-card" id="play-history">
                    <header class="section-heading">
                        <p class="profile-eyebrow">PAST SESSIONS</p>
                        <h2>Play history and receipts</h2>
                        <p>Your completed and cancelled bookings, including their receipt details.</p>
                    </header>

                    <?php if (count($playHistory) > 0) { ?>
                        <?php foreach ($playHistory as $booking) { ?>
                            <article class="booking-card">
                                <section class="booking-card-description">
                                    <p class="booking-type"><?php echo htmlspecialchars($booking["BookingType"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <h3><?php echo htmlspecialchars($booking["PlaceName"], ENT_QUOTES, "UTF-8"); ?></h3>
                                    <p class="booking-location"><?php echo htmlspecialchars($booking["Location"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <?php if ((int)$booking["SlotsReserved"] > 1) { ?>
                                        <p class="booking-location"><?php echo (int)$booking["SlotsReserved"]; ?> slots reserved</p>
                                    <?php } ?>
                                    <p class="booking-location">Receipt IDs: <?php echo htmlspecialchars($booking["BookingIDsText"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <p class="booking-location">Status: <?php echo htmlspecialchars($booking["BookingStatus"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <p class="booking-location">Created: <?php echo htmlspecialchars($booking["CreatedAtText"], ENT_QUOTES, "UTF-8"); ?></p>
                                </section>

                                <section class="booking-time">
                                    <p><?php echo htmlspecialchars($booking["PlayDate"], ENT_QUOTES, "UTF-8"); ?></p>
                                    <p><?php echo htmlspecialchars($booking["PlayTime"], ENT_QUOTES, "UTF-8"); ?></p>
                                </section>

                                <p class="booking-price">
                                    ₱<?php
                                    $historyTotal = (float)$booking["Price"];
                                    if ($booking["BookingType"] === "Open play") {
                                        $historyTotal *= (int)$booking["SlotsReserved"];
                                    }
                                    echo number_format($historyTotal, 2);
                                    ?>
                                </p>
                            </article>
                        <?php } ?>
                    <?php } else { ?>
                        <section class="empty-state">
                            <strong class="empty-state-icon" aria-hidden="true"><i class="fa-solid fa-clock-rotate-left"></i></strong>
                            <h3>No play history yet</h3>
                            <p>Past or cancelled activity will appear here.</p>
                        </section>
                    <?php } ?>
                </section>

                <section class="profile-content-card" id="edit-profile">
                    <header class="section-heading">
                        <p class="profile-eyebrow">YOUR ACCOUNT</p>
                        <h2>Edit profile</h2>
                        <p>Update your name, profile picture, and player information.</p>
                    </header>

                    <form class="profile-edit-form" action="profile.php#edit-profile" method="POST" enctype="multipart/form-data">
                        <label for="firstname">
                            First name
                            <input id="firstname" name="firstname" type="text" value="<?php echo htmlspecialchars($firstname, ENT_QUOTES, "UTF-8"); ?>" required>
                        </label>

                        <label for="lastname">
                            Last name
                            <input id="lastname" name="lastname" type="text" value="<?php echo htmlspecialchars($lastname, ENT_QUOTES, "UTF-8"); ?>" required>
                        </label>

                        <label for="playeremail">
                            Email
                            <input id="playeremail" type="email" value="<?php echo htmlspecialchars($playerEmail, ENT_QUOTES, "UTF-8"); ?>" readonly>
                        </label>

                        <label for="contactnumber">
                            Contact number
                            <input id="contactnumber" name="contactnumber" type="tel" value="<?php echo htmlspecialchars($contactnumber, ENT_QUOTES, "UTF-8"); ?>">
                        </label>

                        <label for="dateofbirth">
                            Date of birth
                            <input id="dateofbirth" name="dateofbirth" type="date" value="<?php echo htmlspecialchars($dateofbirth, ENT_QUOTES, "UTF-8"); ?>">
                        </label>

                        <label for="city">
                            City
                            <input id="city" name="city" type="text" value="<?php echo htmlspecialchars($city, ENT_QUOTES, "UTF-8"); ?>" required>
                        </label>

                        <label for="preferredsport">
                            Preferred sport
                            <input id="preferredsport" type="text" value="<?php echo htmlspecialchars($preferredsport, ENT_QUOTES, "UTF-8"); ?>" readonly>
                        </label>

                        <label for="skilllevel">
                            Pickleball skill level
                            <select id="skilllevel" name="skilllevel" required>
                                <option value="beginner" <?php if (strtolower($skilllevel) === "beginner") { echo "selected"; } ?>>Beginner</option>
                                <option value="intermediate" <?php if (strtolower($skilllevel) === "intermediate") { echo "selected"; } ?>>Intermediate</option>
                                <option value="advanced" <?php if (strtolower($skilllevel) === "advanced") { echo "selected"; } ?>>Advanced</option>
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