<?php
// Starts the player session and allows only player accounts to book or cancel.
session_start();

if (
    !isset($_SESSION["accountrole"]) ||
    strtolower($_SESSION["accountrole"]) !== "player"
) {
    header("Location: login.html");
    exit;
}

date_default_timezone_set("Asia/Manila");

/* Escapes text for the direct SQL string queries used in this project. */
function sqlLiteralText($value)
{
    $value = str_replace("\0", "", (string)$value);
    return "N'" . str_replace("'", "''", $value) . "'";
}

/* Converts a validated integer to a SQL integer literal. */
function sqlLiteralInteger($value)
{
    return (string)(int)$value;
}

/* Converts a numeric value to a SQL decimal literal. */
function sqlLiteralDecimal($value)
{
    return number_format((float)$value, 2, ".", "");
}

$playerEmail = trim($_SESSION["playeremail"] ?? "");
$playerName = trim(
    ($_SESSION["firstname"] ?? "") . " " . ($_SESSION["lastname"] ?? "")
);

$bookingType = trim($_POST["bookingtype"] ?? "");
$bookingDate = trim($_POST["bookingdate"] ?? "");
$bookingTime = trim($_POST["bookingtime"] ?? "");
$courtName = trim($_POST["courtname"] ?? "");
$city = trim($_POST["city"] ?? "");
$sessionID = (int)($_POST["session_id"] ?? 0);
$courtBookingID = (int)($_POST["courtbookingid"] ?? 0);
$slotsToBook = max(1, (int)($_POST["slots_to_book"] ?? 1));

$bookingSuccess = false;
$bookingMessage = "";
$bookingConfirmation = "";
$bookingPlaceName = "";
$bookingPrice = 0;
$backLink = "profile.php";
$timezone = new DateTimeZone("Asia/Manila");

$serverName = "BRANIA\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "PADDLE PETAL",
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);

if ($conn === false) {
    die("The booking could not be processed. Check the database connection.");
}

/* Cancels one upcoming court booking belonging to the signed-in player. */
if ($_SERVER["REQUEST_METHOD"] === "POST" && $bookingType === "cancel_court") {
    if ($playerEmail === "" || $courtBookingID < 1) {
        $bookingMessage = "The court booking could not be identified.";
    } elseif (sqlsrv_begin_transaction($conn) === false) {
        $bookingMessage = "The cancellation could not be started. Please try again.";
    } else {
        $cancelSucceeded = false;

        $findBookingSQL = "SELECT TOP 1
                               CourtName,
                               City,
                               CONVERT(VARCHAR(10), BookingDate, 23) AS BookingDateText,
                               CONVERT(VARCHAR(5), StartTime, 108) AS StartTimeText,
                               HourlyRate
                           FROM dbo.CourtBookings WITH (UPDLOCK, HOLDLOCK)
                           WHERE CourtBookingID = " . sqlLiteralInteger($courtBookingID) . "
                             AND PlayerEmail = " . sqlLiteralText($playerEmail) . "
                             AND BookingStatus <> 'Cancelled'";

        $findBookingResult = sqlsrv_query($conn, $findBookingSQL);

        if ($findBookingResult === false) {
            $bookingMessage = "The court booking could not be checked.";
        } else {
            $courtBooking = sqlsrv_fetch_array($findBookingResult, SQLSRV_FETCH_ASSOC);

            if (!is_array($courtBooking)) {
                $bookingMessage = "This active court booking could not be found.";
            } else {
                $bookingPlaceName = trim((string)$courtBooking["CourtName"]);
                $city = trim((string)$courtBooking["City"]);
                $bookingDate = trim((string)$courtBooking["BookingDateText"]);
                $bookingTime = trim((string)$courtBooking["StartTimeText"]);
                $bookingPrice = (float)$courtBooking["HourlyRate"];

                $courtStart = DateTime::createFromFormat(
                    "!Y-m-d H:i",
                    $bookingDate . " " . $bookingTime,
                    $timezone
                );
                $now = new DateTime("now", $timezone);

                if ($courtStart === false || $courtStart <= $now) {
                    $bookingMessage = "This court time has already started or passed.";
                } else {
                    $cancelSQL = "UPDATE dbo.CourtBookings
                                  SET BookingStatus = 'Cancelled'
                                  WHERE CourtBookingID = " . sqlLiteralInteger($courtBookingID) . "
                                    AND PlayerEmail = " . sqlLiteralText($playerEmail) . "
                                    AND BookingStatus <> 'Cancelled'";

                    $cancelResult = sqlsrv_query($conn, $cancelSQL);

                    if ($cancelResult === false) {
                        $bookingMessage = "The court booking could not be cancelled.";
                    } elseif (sqlsrv_rows_affected($cancelResult) < 1) {
                        $bookingMessage = "This court booking was already cancelled.";
                    } else {
                        $cancelSucceeded = true;
                    }
                }
            }
        }

        if ($cancelSucceeded && $bookingMessage === "") {
            if (sqlsrv_commit($conn)) {
                $bookingSuccess = true;
            } else {
                sqlsrv_rollback($conn);
                $bookingMessage = "The cancellation could not be confirmed. Please try again.";
            }
        } else {
            sqlsrv_rollback($conn);
        }
    }

/* Books one court for one one-hour time slot. */
} elseif ($_SERVER["REQUEST_METHOD"] === "POST" && $bookingType === "court") {
    $backLink = "court-details.php?courtname=" . urlencode($courtName)
        . "&city=" . urlencode($city)
        . "&bookingdate=" . urlencode($bookingDate)
        . "#available-schedule";

    $dateObject = DateTime::createFromFormat("!Y-m-d", $bookingDate, $timezone);
    $timeObject = DateTime::createFromFormat("!H:i", $bookingTime, $timezone);
    $now = new DateTime("now", $timezone);

    if ($playerEmail === "") {
        $bookingMessage = "Your player account email could not be identified. Sign in again.";
    } elseif ($courtName === "" || $city === "") {
        $bookingMessage = "The selected court could not be identified.";
    } elseif (
        $dateObject === false ||
        $dateObject->format("Y-m-d") !== $bookingDate ||
        $bookingDate < date("Y-m-d")
    ) {
        $bookingMessage = "Choose a valid booking date.";
    } elseif (
        $timeObject === false ||
        $timeObject->format("H:i") !== $bookingTime
    ) {
        $bookingMessage = "Choose one valid court time.";
    } else {
        $requestedStart = DateTime::createFromFormat(
            "!Y-m-d H:i",
            $bookingDate . " " . $bookingTime,
            $timezone
        );

        if ($requestedStart === false || $requestedStart <= $now) {
            $bookingMessage = "The selected court time has already passed.";
        } elseif (sqlsrv_begin_transaction($conn) === false) {
            $bookingMessage = "The booking could not be started. Please try again.";
        } else {
            $courtInsertSucceeded = false;

            $courtSQL = "SELECT TOP 1
                             courtname,
                             city,
                             price,
                             HostEmail,
                             CONVERT(VARCHAR(5), opening_time, 108) AS opening_time_text,
                             CONVERT(VARCHAR(5), closing_time, 108) AS closing_time_text
                         FROM dbo.Courts WITH (UPDLOCK, HOLDLOCK)
                         WHERE courtname = " . sqlLiteralText($courtName) . "
                           AND city = " . sqlLiteralText($city) . "
                           AND availability = 'Available'";

            $courtResult = sqlsrv_query($conn, $courtSQL);

            if ($courtResult === false) {
                $bookingMessage = "The selected court could not be checked.";
            } else {
                $court = sqlsrv_fetch_array($courtResult, SQLSRV_FETCH_ASSOC);

                if (!is_array($court)) {
                    $bookingMessage = "This court is no longer available.";
                } else {
                    $bookingPlaceName = trim((string)$court["courtname"]);
                    $city = trim((string)$court["city"]);
                    $bookingPrice = (float)$court["price"];
                    $hostEmail = trim((string)($court["HostEmail"] ?? ""));
                    $openingTime = trim((string)($court["opening_time_text"] ?? ""));
                    $closingTime = trim((string)($court["closing_time_text"] ?? ""));

                    if ($openingTime === "" || $closingTime === "") {
                        $bookingMessage = "This court has no operating hours saved.";
                    } else {
                        $openingObject = DateTime::createFromFormat("!H:i", $openingTime, $timezone);
                        $closingObject = DateTime::createFromFormat("!H:i", $closingTime, $timezone);
                        $slotEndObject = clone $timeObject;
                        $slotEndObject->modify("+1 hour");

                        if (
                            $openingObject === false ||
                            $closingObject === false ||
                            $closingObject <= $openingObject
                        ) {
                            $bookingMessage = "The court's saved operating hours are invalid.";
                        } elseif (
                            $timeObject < $openingObject ||
                            $slotEndObject > $closingObject
                        ) {
                            $bookingMessage = "Choose an hour within this court's operating hours.";
                        } else {
                            $slotEnd = $slotEndObject->format("H:i");
                            $hostClause = "";

                            if ($hostEmail !== "") {
                                $hostClause = " AND HostEmail = " . sqlLiteralText($hostEmail);
                            }

                            $blockedSQL = "SELECT TOP 1 BlockID
                                           FROM dbo.CourtUnavailableHours
                                           WHERE CourtName = " . sqlLiteralText($bookingPlaceName) . "
                                             AND City = " . sqlLiteralText($city) . "
                                             AND BlockDate = " . sqlLiteralText($bookingDate) . "
                                             " . $hostClause . "
                                             AND StartTime < CAST(" . sqlLiteralText($slotEnd) . " AS time(0))
                                             AND EndTime > CAST(" . sqlLiteralText($bookingTime) . " AS time(0))";

                            $blockedResult = sqlsrv_query($conn, $blockedSQL);

                            if ($blockedResult === false) {
                                $bookingMessage = "The court's unavailable hours could not be checked.";
                            } else {
                                $blockedRow = sqlsrv_fetch_array($blockedResult, SQLSRV_FETCH_ASSOC);

                                if (is_array($blockedRow)) {
                                    $bookingMessage = "This court hour is blocked. Choose another time.";
                                } else {
                                    $countSQL = "SELECT COUNT(*) AS BookedCount
                                                 FROM dbo.CourtBookings
                                                 WHERE CourtName = " . sqlLiteralText($bookingPlaceName) . "
                                                   AND City = " . sqlLiteralText($city) . "
                                                   AND BookingDate = " . sqlLiteralText($bookingDate) . "
                                                   AND StartTime = CAST(" . sqlLiteralText($bookingTime) . " AS time(0))
                                                   AND BookingStatus <> 'Cancelled'";

                                    $countResult = sqlsrv_query($conn, $countSQL);

                                    if ($countResult === false) {
                                        $bookingMessage = "The selected court hour could not be checked.";
                                    } else {
                                        $countRow = sqlsrv_fetch_array($countResult, SQLSRV_FETCH_ASSOC);
                                        $bookedCount = (int)($countRow["BookedCount"] ?? 0);

                                        if ($bookedCount > 0) {
                                            $bookingMessage = "This hour is already booked. Choose another time.";
                                        } else {
                                            $insertSQL = "INSERT INTO dbo.CourtBookings
                                                          (CourtName, City, PlayerEmail, PlayerName,
                                                           BookingDate, StartTime, HourlyRate,
                                                           BookingStatus, CreatedAt)
                                                          VALUES (
                                                              " . sqlLiteralText($bookingPlaceName) . ",
                                                              " . sqlLiteralText($city) . ",
                                                              " . sqlLiteralText($playerEmail) . ",
                                                              " . sqlLiteralText($playerName) . ",
                                                              " . sqlLiteralText($bookingDate) . ",
                                                              CAST(" . sqlLiteralText($bookingTime) . " AS time(0)),
                                                              " . sqlLiteralDecimal($bookingPrice) . ",
                                                              'Confirmed',
                                                              SYSDATETIME()
                                                          )";

                                            $insertResult = sqlsrv_query($conn, $insertSQL);

                                            if ($insertResult === false) {
                                                $bookingMessage = "The court booking could not be saved.";
                                            } else {
                                                $courtInsertSucceeded = true;
                                                $bookingSuccess = true;
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }

            if ($courtInsertSucceeded && $bookingMessage === "") {
                if (!sqlsrv_commit($conn)) {
                    sqlsrv_rollback($conn);
                    $bookingSuccess = false;
                    $bookingMessage = "The court booking could not be confirmed. Please try again.";
                }
            } else {
                sqlsrv_rollback($conn);
            }
        }
    }

/* Joins an upcoming open-play session and reuses cancelled rows when available. */
} elseif ($_SERVER["REQUEST_METHOD"] === "POST" && $bookingType === "openplay") {
    $backLink = "openplay.php";

    if ($playerEmail === "") {
        $bookingMessage = "Your player account email could not be identified. Sign in again.";
    } elseif ($sessionID < 1 || $slotsToBook < 1) {
        $bookingMessage = "Choose a valid open-play session and number of slots.";
    } elseif (sqlsrv_begin_transaction($conn) === false) {
        $bookingMessage = "The open-play booking could not be started. Please try again.";
    } else {
        $openPlaySucceeded = false;

        $sessionSQL = "SELECT
                           SessionID,
                           SessionName,
                           CourtName,
                           City,
                           CONVERT(VARCHAR(10), PlayDate, 23) AS PlayDateText,
                           CONVERT(VARCHAR(5), StartTime, 108) AS StartTimeText,
                           Fee,
                           PlayerCapacity
                       FROM dbo.HostOpenPlaySessions WITH (UPDLOCK, HOLDLOCK)
                       WHERE SessionID = " . sqlLiteralInteger($sessionID) . "
                         AND IsActive = 1";

        $sessionResult = sqlsrv_query($conn, $sessionSQL);

        if ($sessionResult === false) {
            $bookingMessage = "The selected open-play session could not be checked.";
        } else {
            $session = sqlsrv_fetch_array($sessionResult, SQLSRV_FETCH_ASSOC);

            if (!is_array($session)) {
                $bookingMessage = "This open-play session is no longer available.";
            } else {
                $bookingPlaceName = trim((string)$session["SessionName"]);
                $courtName = trim((string)$session["CourtName"]);
                $city = trim((string)$session["City"]);
                $bookingDate = trim((string)$session["PlayDateText"]);
                $bookingTime = trim((string)$session["StartTimeText"]);
                $slotFee = (float)$session["Fee"];
                $capacity = (int)$session["PlayerCapacity"];

                $sessionStart = DateTime::createFromFormat(
                    "!Y-m-d H:i",
                    $bookingDate . " " . $bookingTime,
                    $timezone
                );

                if ($sessionStart === false || $sessionStart <= new DateTime("now", $timezone)) {
                    $bookingMessage = "This session has already started or passed.";
                } elseif ($capacity < 1) {
                    $bookingMessage = "This session has no available player slots.";
                } else {
                    $activeCountSQL = "SELECT COUNT(*) AS BookedCount
                                       FROM dbo.OpenPlayBookings
                                       WHERE SessionID = " . sqlLiteralInteger($sessionID) . "
                                         AND BookingStatus <> 'Cancelled'";

                    $activeCountResult = sqlsrv_query($conn, $activeCountSQL);

                    if ($activeCountResult === false) {
                        $bookingMessage = "The session capacity could not be checked.";
                    } else {
                        $activeCountRow = sqlsrv_fetch_array($activeCountResult, SQLSRV_FETCH_ASSOC);
                        $activeSlots = (int)($activeCountRow["BookedCount"] ?? 0);
                        $remainingSlots = max(0, $capacity - $activeSlots);

                        $duplicateSQL = "SELECT TOP 1 OpenPlayBookingID
                                         FROM dbo.OpenPlayBookings
                                         WHERE SessionID = " . sqlLiteralInteger($sessionID) . "
                                           AND PlayerEmail = " . sqlLiteralText($playerEmail) . "
                                           AND BookingStatus <> 'Cancelled'";

                        $duplicateResult = sqlsrv_query($conn, $duplicateSQL);

                        if ($duplicateResult === false) {
                            $bookingMessage = "Your existing session booking could not be checked.";
                        } else {
                            $activePlayerBooking = sqlsrv_fetch_array(
                                $duplicateResult,
                                SQLSRV_FETCH_ASSOC
                            );

                            if (is_array($activePlayerBooking)) {
                                $bookingMessage = "You have already joined this open-play session.";
                            } elseif ($slotsToBook > $remainingSlots) {
                                $bookingMessage = "There are only " . $remainingSlots . " slot(s) left.";
                            } else {
                                /*
                                 * Reuse cancelled rows for this player and session.
                                 * This allows rebooking when the database has a unique
                                 * constraint on SessionID and PlayerEmail.
                                 */
                                $cancelledSQL = "SELECT TOP (" . sqlLiteralInteger($slotsToBook) . ")
                                                     OpenPlayBookingID
                                                 FROM dbo.OpenPlayBookings WITH (UPDLOCK, HOLDLOCK)
                                                 WHERE SessionID = " . sqlLiteralInteger($sessionID) . "
                                                   AND PlayerEmail = " . sqlLiteralText($playerEmail) . "
                                                   AND BookingStatus = 'Cancelled'
                                                 ORDER BY OpenPlayBookingID";

                                $cancelledResult = sqlsrv_query($conn, $cancelledSQL);

                                if ($cancelledResult === false) {
                                    $bookingMessage = "Your cancelled session booking could not be checked.";
                                } else {
                                    $cancelledIDs = array();

                                    while ($cancelledRow = sqlsrv_fetch_array(
                                        $cancelledResult,
                                        SQLSRV_FETCH_ASSOC
                                    )) {
                                        $cancelledIDs[] = (int)$cancelledRow["OpenPlayBookingID"];
                                    }

                                    $reusedCount = count($cancelledIDs);

                                    if ($reusedCount > 0) {
                                        $safeIDs = array_map("intval", $cancelledIDs);

                                        $reactivateSQL = "UPDATE dbo.OpenPlayBookings
                                                          SET BookingStatus = 'Confirmed',
                                                              CreatedAt = SYSDATETIME(),
                                                              PlayerName = " . sqlLiteralText($playerName) . ",
                                                              PlaceName = " . sqlLiteralText($bookingPlaceName) . ",
                                                              BookingDate = " . sqlLiteralText($bookingDate) . ",
                                                              StartTime = CAST(" . sqlLiteralText($bookingTime) . " AS time(0)),
                                                              Fee = " . sqlLiteralDecimal($slotFee) . "
                                                          WHERE SessionID = " . sqlLiteralInteger($sessionID) . "
                                                            AND PlayerEmail = " . sqlLiteralText($playerEmail) . "
                                                            AND BookingStatus = 'Cancelled'
                                                            AND OpenPlayBookingID IN (" . implode(",", $safeIDs) . ")";

                                        $reactivateResult = sqlsrv_query($conn, $reactivateSQL);

                                        if ($reactivateResult === false) {
                                            $bookingMessage = "Your previous cancelled booking could not be reactivated.";
                                        }
                                    }

                                    if ($bookingMessage === "") {
                                        $newRowsNeeded = $slotsToBook - $reusedCount;

                                        $insertSQL = "INSERT INTO dbo.OpenPlayBookings
                                                      (SessionID, PlaceName, PlayerEmail, PlayerName,
                                                       BookingDate, StartTime, Fee, BookingStatus, CreatedAt)
                                                      VALUES (
                                                          " . sqlLiteralInteger($sessionID) . ",
                                                          " . sqlLiteralText($bookingPlaceName) . ",
                                                          " . sqlLiteralText($playerEmail) . ",
                                                          " . sqlLiteralText($playerName) . ",
                                                          " . sqlLiteralText($bookingDate) . ",
                                                          CAST(" . sqlLiteralText($bookingTime) . " AS time(0)),
                                                          " . sqlLiteralDecimal($slotFee) . ",
                                                          'Confirmed',
                                                          SYSDATETIME()
                                                      )";

                                        for ($slotIndex = 0; $slotIndex < $newRowsNeeded; $slotIndex++) {
                                            $insertResult = sqlsrv_query($conn, $insertSQL);

                                            if ($insertResult === false) {
                                                $bookingMessage = "The open-play booking could not be saved.";
                                                break;
                                            }
                                        }

                                        if ($bookingMessage === "") {
                                            $bookingPrice = $slotFee * $slotsToBook;
                                            $slotsToBook = $slotsToBook;
                                            $openPlaySucceeded = true;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        if ($openPlaySucceeded && $bookingMessage === "") {
            if (sqlsrv_commit($conn)) {
                $bookingSuccess = true;
            } else {
                sqlsrv_rollback($conn);
                $bookingMessage = "The open-play booking could not be confirmed. Please try again.";
            }
        } else {
            sqlsrv_rollback($conn);
        }
    }

/* Cancels all active slots the player reserved for an upcoming open-play session. */
} elseif ($_SERVER["REQUEST_METHOD"] === "POST" && $bookingType === "leave_openplay") {
    $backLink = "profile.php";

    if ($playerEmail === "" || $sessionID < 1) {
        $bookingMessage = "The open-play reservation could not be identified.";
    } elseif (sqlsrv_begin_transaction($conn) === false) {
        $bookingMessage = "The cancellation could not be started. Please try again.";
    } else {
        $leaveSucceeded = false;

        $sessionLockSQL = "SELECT
                               SessionID,
                               SessionName,
                               CONVERT(VARCHAR(10), PlayDate, 23) AS PlayDateText,
                               CONVERT(VARCHAR(5), StartTime, 108) AS StartTimeText
                           FROM dbo.HostOpenPlaySessions WITH (UPDLOCK, HOLDLOCK)
                           WHERE SessionID = " . sqlLiteralInteger($sessionID);

        $sessionLockResult = sqlsrv_query($conn, $sessionLockSQL);

        if ($sessionLockResult === false) {
            $bookingMessage = "The selected session could not be checked.";
        } else {
            $session = sqlsrv_fetch_array($sessionLockResult, SQLSRV_FETCH_ASSOC);

            if (!is_array($session)) {
                $bookingMessage = "The selected session could not be found.";
            } else {
                $bookingPlaceName = trim((string)$session["SessionName"]);
                $bookingDate = trim((string)$session["PlayDateText"]);
                $bookingTime = trim((string)$session["StartTimeText"]);

                $sessionStart = DateTime::createFromFormat(
                    "!Y-m-d H:i",
                    $bookingDate . " " . $bookingTime,
                    $timezone
                );

                if ($sessionStart === false || $sessionStart <= new DateTime("now", $timezone)) {
                    $bookingMessage = "This session has already started or passed.";
                } else {
                    $cancelSQL = "UPDATE dbo.OpenPlayBookings
                                  SET BookingStatus = 'Cancelled'
                                  WHERE SessionID = " . sqlLiteralInteger($sessionID) . "
                                    AND PlayerEmail = " . sqlLiteralText($playerEmail) . "
                                    AND BookingStatus <> 'Cancelled'";

                    $cancelResult = sqlsrv_query($conn, $cancelSQL);

                    if ($cancelResult === false) {
                        $bookingMessage = "The open-play reservation could not be cancelled.";
                    } elseif (sqlsrv_rows_affected($cancelResult) < 1) {
                        $bookingMessage = "No active reservation was found for this session.";
                    } else {
                        $slotsToBook = (int)sqlsrv_rows_affected($cancelResult);
                        $leaveSucceeded = true;
                    }
                }
            }
        }

        if ($leaveSucceeded && $bookingMessage === "") {
            if (sqlsrv_commit($conn)) {
                $bookingSuccess = true;
            } else {
                sqlsrv_rollback($conn);
                $bookingMessage = "The cancellation could not be confirmed. Please try again.";
            }
        } else {
            sqlsrv_rollback($conn);
        }
    }
} else {
    $bookingMessage = "Submit a booking or cancellation from your account.";
}

/* Prepares a clear confirmation for the Bootstrap modal. */
if ($bookingSuccess && $bookingType === "court") {
    $bookingConfirmation = $bookingPlaceName . " — " . $bookingDate . " at " . $bookingTime;
} elseif ($bookingSuccess && $bookingType === "openplay") {
    $bookingConfirmation = $bookingPlaceName
        . " at " . $courtName . ", " . $city
        . " — " . $bookingDate . " at " . $bookingTime
        . " — " . $slotsToBook . " slot(s)";
} elseif ($bookingSuccess && $bookingType === "cancel_court") {
    $bookingConfirmation = $bookingPlaceName
        . " — " . $bookingDate . " at " . $bookingTime
        . " — the court hour is available again.";
} elseif ($bookingSuccess && $bookingType === "leave_openplay") {
    $bookingConfirmation = $bookingPlaceName
        . " — " . $bookingDate . " at " . $bookingTime
        . " — " . $slotsToBook . " slot(s) are available again.";
}

sqlsrv_close($conn);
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
                <a class="nav-link" href="court.php#courts">Book a court</a>
                <a class="nav-link" href="openplay.php">Open play</a>
            </nav>

            <section class="account-controls">
                <a class="profile-display text-decoration-none" href="profile.php">
                    <strong class="profile-icon" aria-hidden="true">
                        <i class="fa-regular fa-user"></i>
                    </strong>
                    <p class="profile-name"><?php echo htmlspecialchars($playerName, ENT_QUOTES, "UTF-8"); ?></p>
                </a>
            </section>
        </section>
    </header>

    <main class="container py-5">
        <h1 class="mb-3">Booking status</h1>

        <?php if ($bookingMessage !== "") { ?>
            <section class="alert alert-danger" role="alert">
                <h2 class="h5">Booking not completed</h2>
                <p class="mb-3"><?php echo htmlspecialchars($bookingMessage, ENT_QUOTES, "UTF-8"); ?></p>
                <a class="btn btn-primary" href="<?php echo htmlspecialchars($backLink, ENT_QUOTES, "UTF-8"); ?>">Back</a>
            </section>
        <?php } ?>

        <?php if ($bookingSuccess) { ?>
            <p>Your request was completed successfully.</p>
        <?php } ?>
    </main>

    <section class="modal fade" id="booking-confirmation-modal" tabindex="-1" aria-labelledby="booking-confirmation-title" aria-hidden="true">
        <section class="modal-dialog modal-dialog-centered">
            <article class="modal-content booking-modal-content">
                <header class="modal-header">
                    <h2 class="modal-title fs-5" id="booking-confirmation-title">
                        <?php
                        if ($bookingType === "cancel_court") {
                            echo "Court booking cancelled";
                        } elseif ($bookingType === "leave_openplay") {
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
                        if ($bookingType === "cancel_court") {
                            echo "Your court hour is available again.";
                        } elseif ($bookingType === "leave_openplay") {
                            echo "Your reserved session slots are available again.";
                        } else {
                            echo "Your booking was saved successfully.";
                        }
                        ?>
                    </p>

                    <p class="booking-confirmation-details">
                        <?php echo htmlspecialchars($bookingConfirmation, ENT_QUOTES, "UTF-8"); ?>
                    </p>

                    <?php if ($bookingType === "court" || $bookingType === "openplay") { ?>
                        <p class="booking-demo-note">
                            Total fee: ₱<?php echo number_format((float)$bookingPrice, 2); ?>
                        </p>
                    <?php } ?>
                </section>

                <footer class="modal-footer">
                    <a class="btn btn-primary" href="<?php echo htmlspecialchars($backLink, ENT_QUOTES, "UTF-8"); ?>">Done</a>
                </footer>
            </article>
        </section>
    </section>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>

    <?php if ($bookingSuccess) { ?>
        <script>
            bootstrap.Modal.getOrCreateInstance(
                document.getElementById("booking-confirmation-modal")
            ).show();
        </script>
    <?php } ?>
</body>
</html>