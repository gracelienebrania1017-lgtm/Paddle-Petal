<?php
session_start();

/* Read an array value, with a fallback when it is missing. */
function readValue($source, $key, $default = "")
{
    return isset($source[$key]) ? $source[$key] : $default;
}

/* Escape text before adding it to a SQL Server string literal. */
function sqlText($value)
{
    $value = str_replace("\0", "", (string)$value);
    return "N'" . str_replace("'", "''", $value) . "'";
}

/* Convert numeric input to a safe whole-number SQL value. */
function sqlInteger($value)
{
    return is_numeric($value) ? (string)(int)$value : "0";
}

/* Convert numeric input to a safe decimal SQL value. */
function sqlDecimal($value)
{
    return is_numeric($value)
        ? number_format((float)$value, 2, ".", "")
        : "0.00";
}

/* Require a signed-in host before loading the dashboard. */
if (!isset($_SESSION["accountrole"])) {
    header("Location: login.html");
    exit;
}

if (strtolower((string)$_SESSION["accountrole"]) !== "host") {
    header("Location: court.php");
    exit;
}

/* Read the signed-in host details from the login session. */
$hostEmail = trim((string)readValue($_SESSION, "playeremail"));
$hostFirstName = (string)readValue($_SESSION, "firstname");
$hostLastName = (string)readValue($_SESSION, "lastname");
$hostName = trim($hostFirstName . " " . $hostLastName);

$managerMessage = "";
$managerError = false;

/* Connect to the Paddle Petal SQL Server database. */
$serverName = "BRANIA\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "PADDLE PETAL",
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);

if ($conn === false) {
    die(print_r(sqlsrv_errors(), true));
}

/* Save a court or open-play image and return its relative path. */
function uploadManagerImage($uploadedImage, $folderName, $filePrefix)
{
    if (!is_array($uploadedImage) || !isset($uploadedImage["error"])) {
        return "";
    }

    if ($uploadedImage["error"] === UPLOAD_ERR_NO_FILE) {
        return "";
    }

    if ($uploadedImage["error"] !== UPLOAD_ERR_OK) {
        return false;
    }

    if (
        empty($uploadedImage["tmp_name"]) ||
        !is_uploaded_file($uploadedImage["tmp_name"]) ||
        $uploadedImage["size"] > 5 * 1024 * 1024
    ) {
        return false;
    }

    $imageDetails = getimagesize($uploadedImage["tmp_name"]);

    if ($imageDetails === false) {
        return false;
    }

    $allowedTypes = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/gif" => "gif",
        "image/webp" => "webp"
    ];

    $imageType = $imageDetails["mime"] ?? "";

    if (!isset($allowedTypes[$imageType])) {
        return false;
    }

    if (!in_array($folderName, ["courts", "openplay"], true)) {
        return false;
    }

    $uploadFolder = __DIR__ . DIRECTORY_SEPARATOR . "images" .
        DIRECTORY_SEPARATOR . $folderName;

    if (
        !is_dir($uploadFolder) &&
        !mkdir($uploadFolder, 0755, true) &&
        !is_dir($uploadFolder)
    ) {
        return false;
    }

    $imageFileName = $filePrefix . "_" . bin2hex(random_bytes(12)) .
        "." . $allowedTypes[$imageType];

    $destination = $uploadFolder . DIRECTORY_SEPARATOR . $imageFileName;

    if (!move_uploaded_file($uploadedImage["tmp_name"], $destination)) {
        return false;
    }

    return "images/" . $folderName . "/" . $imageFileName;
}

/* Process host dashboard forms. */
if (isset($_POST["manager_action"])) {
    $managerAction = (string)readValue($_POST, "manager_action");

    /* Add a court listing for this host. */
    if ($managerAction === "create_court") {
        $courtName = trim((string)readValue($_POST, "courtname"));
        $city = trim((string)readValue($_POST, "city"));
        $price = readValue($_POST, "price");
        $capacity = readValue($_POST, "guest_capacity");
        $openingTime = trim((string)readValue($_POST, "opening_time"));
        $closingTime = trim((string)readValue($_POST, "closing_time"));

        $openingTimeObject = DateTime::createFromFormat("!H:i", $openingTime);
        $closingTimeObject = DateTime::createFromFormat("!H:i", $closingTime);

        if (
            $courtName === "" ||
            $city === "" ||
            !is_numeric($price) ||
            !is_numeric($capacity)
        ) {
            $managerMessage = "Enter the court name, city, valid rate, and slot count.";
            $managerError = true;
        } elseif ((float)$price < 0 || (int)$capacity < 1) {
            $managerMessage = "The hourly rate must be zero or more, and capacity must be at least one.";
            $managerError = true;
        } elseif (
            $openingTimeObject === false ||
            $closingTimeObject === false ||
            $openingTimeObject->format("H:i") !== $openingTime ||
            $closingTimeObject->format("H:i") !== $closingTime ||
            $closingTimeObject <= $openingTimeObject
        ) {
            $managerMessage = "Enter valid operating hours. Closing time must be after opening time.";
            $managerError = true;
        } else {
            $imagePath = uploadManagerImage(
                readValue($_FILES, "court_image"),
                "courts",
                "court"
            );

            if ($imagePath === "") {
                $managerMessage = "Choose a court image to upload.";
                $managerError = true;
            } elseif ($imagePath === false) {
                $managerMessage = "Upload a JPG, PNG, GIF, or WebP image under 5 MB.";
                $managerError = true;
            } else {
                $sql = "INSERT INTO dbo.Courts
                        (courtname, city, price, guest_capacity, image_path,
                         availability, HostEmail, opening_time, closing_time)
                        VALUES (" .
                            sqlText($courtName) . ", " .
                            sqlText($city) . ", " .
                            sqlDecimal($price) . ", " .
                            sqlInteger($capacity) . ", " .
                            sqlText($imagePath) . ", " .
                            "'Available', " .
                            sqlText($hostEmail) . ", " .
                            sqlText($openingTime) . ", " .
                            sqlText($closingTime) .
                        ")";

                $result = sqlsrv_query($conn, $sql);

                if ($result === false) {
                    $savedImage = __DIR__ . DIRECTORY_SEPARATOR .
                        str_replace("/", DIRECTORY_SEPARATOR, $imagePath);

                    if (is_file($savedImage)) {
                        unlink($savedImage);
                    }

                    $managerMessage = "The court could not be created. Check whether its name already exists.";
                    $managerError = true;
                } else {
                    $managerMessage = "The court and its image were added.";
                }
            }
        }
    }

    /* Update a court's price, capacity, hours, status, or image. */
    elseif ($managerAction === "update_court") {
        $courtName = trim((string)readValue($_POST, "courtname"));
        $city = trim((string)readValue($_POST, "city"));
        $price = readValue($_POST, "price");
        $capacity = readValue($_POST, "guest_capacity");
        $openingTime = trim((string)readValue($_POST, "opening_time"));
        $closingTime = trim((string)readValue($_POST, "closing_time"));
        $availability = (string)readValue($_POST, "availability");

        $openingTimeObject = DateTime::createFromFormat("!H:i", $openingTime);
        $closingTimeObject = DateTime::createFromFormat("!H:i", $closingTime);

        if (!is_numeric($price) || !is_numeric($capacity)) {
            $managerMessage = "Enter a valid price and slot count.";
            $managerError = true;
        } elseif ((float)$price < 0 || (int)$capacity < 1) {
            $managerMessage = "Enter a valid price and slot count.";
            $managerError = true;
        } elseif (
            $availability !== "Available" &&
            $availability !== "Unavailable"
        ) {
            $managerMessage = "Choose a valid court status.";
            $managerError = true;
        } elseif (
            $openingTimeObject === false ||
            $closingTimeObject === false ||
            $openingTimeObject->format("H:i") !== $openingTime ||
            $closingTimeObject->format("H:i") !== $closingTime ||
            $closingTimeObject <= $openingTimeObject
        ) {
            $managerMessage = "Enter valid operating hours. Closing time must be after opening time.";
            $managerError = true;
        } else {
            $newImagePath = uploadManagerImage(
                readValue($_FILES, "court_image"),
                "courts",
                "court"
            );

            if ($newImagePath === false) {
                $managerMessage = "Upload a JPG, PNG, GIF, or WebP image under 5 MB.";
                $managerError = true;
            } else {
                $sql = "UPDATE dbo.Courts
                        SET price = " . sqlDecimal($price) . ",
                            guest_capacity = " . sqlInteger($capacity) . ",
                            image_path = COALESCE(NULLIF(" . sqlText($newImagePath) . ", N''), image_path),
                            availability = " . sqlText($availability) . ",
                            opening_time = " . sqlText($openingTime) . ",
                            closing_time = " . sqlText($closingTime) . "
                        WHERE courtname = " . sqlText($courtName) . "
                          AND city = " . sqlText($city) . "
                          AND HostEmail = " . sqlText($hostEmail);

                $result = sqlsrv_query($conn, $sql);

                if ($result === false) {
                    if ($newImagePath !== "") {
                        $savedImage = __DIR__ . DIRECTORY_SEPARATOR .
                            str_replace("/", DIRECTORY_SEPARATOR, $newImagePath);

                        if (is_file($savedImage)) {
                            unlink($savedImage);
                        }
                    }

                    $managerMessage = "The court changes could not be saved.";
                    $managerError = true;
                } else {
                    $managerMessage = "The court details were updated.";
                }
            }
        }
    }

    /* Delete a court only when it has no booking history. */
    elseif ($managerAction === "delete_court") {
        $courtName = trim((string)readValue($_POST, "courtname"));
        $city = trim((string)readValue($_POST, "city"));

        if ($courtName === "" || $city === "") {
            $managerMessage = "Choose a valid court to delete.";
            $managerError = true;
        } elseif (!sqlsrv_begin_transaction($conn)) {
            $managerMessage = "The court could not be deleted. Please try again.";
            $managerError = true;
        } else {
            $courtBookingCheckSQL = "SELECT COUNT(*) AS BookingCount
                                     FROM dbo.CourtBookings
                                     WHERE CourtName = " . sqlText($courtName) . "
                                       AND City = " . sqlText($city);

            $courtBookingCheckResult = sqlsrv_query($conn, $courtBookingCheckSQL);
            $courtBookingCheck = false;

            if ($courtBookingCheckResult !== false) {
                $courtBookingCheck = sqlsrv_fetch_array(
                    $courtBookingCheckResult,
                    SQLSRV_FETCH_ASSOC
                );
            }

            $openPlayBookingCheckSQL = "SELECT COUNT(*) AS BookingCount
                                        FROM dbo.OpenPlayBookings AS b
                                        INNER JOIN dbo.HostOpenPlaySessions AS s
                                            ON b.SessionID = s.SessionID
                                        WHERE s.HostEmail = " . sqlText($hostEmail) . "
                                          AND s.CourtName = " . sqlText($courtName) . "
                                          AND s.City = " . sqlText($city);

            $openPlayBookingCheckResult = sqlsrv_query($conn, $openPlayBookingCheckSQL);
            $openPlayBookingCheck = false;

            if ($openPlayBookingCheckResult !== false) {
                $openPlayBookingCheck = sqlsrv_fetch_array(
                    $openPlayBookingCheckResult,
                    SQLSRV_FETCH_ASSOC
                );
            }

            if (
                $courtBookingCheckResult === false ||
                $openPlayBookingCheckResult === false ||
                $courtBookingCheck === false ||
                $openPlayBookingCheck === false
            ) {
                sqlsrv_rollback($conn);
                $managerMessage = "The booking history could not be checked, so the court was not deleted.";
                $managerError = true;
            } elseif (
                (int)$courtBookingCheck["BookingCount"] > 0 ||
                (int)$openPlayBookingCheck["BookingCount"] > 0
            ) {
                sqlsrv_rollback($conn);
                $managerMessage = "This court has booking history. Set its status to Unavailable to keep player receipts and history.";
                $managerError = true;
            } else {
                $deleteSessionsSQL = "DELETE FROM dbo.HostOpenPlaySessions
                                      WHERE HostEmail = " . sqlText($hostEmail) . "
                                        AND CourtName = " . sqlText($courtName) . "
                                        AND City = " . sqlText($city);

                $deleteSessionsResult = sqlsrv_query($conn, $deleteSessionsSQL);

                $deleteBlocksSQL = "DELETE FROM dbo.CourtUnavailableHours
                                    WHERE HostEmail = " . sqlText($hostEmail) . "
                                      AND CourtName = " . sqlText($courtName) . "
                                      AND City = " . sqlText($city);

                $deleteBlocksResult = false;

                if ($deleteSessionsResult !== false) {
                    $deleteBlocksResult = sqlsrv_query($conn, $deleteBlocksSQL);
                }

                $deleteCourtSQL = "DELETE FROM dbo.Courts
                                   WHERE courtname = " . sqlText($courtName) . "
                                     AND city = " . sqlText($city) . "
                                     AND HostEmail = " . sqlText($hostEmail);

                $deleteCourtResult = false;

                if ($deleteBlocksResult !== false) {
                    $deleteCourtResult = sqlsrv_query($conn, $deleteCourtSQL);
                }

                if (
                    $deleteSessionsResult === false ||
                    $deleteBlocksResult === false ||
                    $deleteCourtResult === false ||
                    sqlsrv_rows_affected($deleteCourtResult) < 1
                ) {
                    sqlsrv_rollback($conn);
                    $managerMessage = "The court could not be deleted. Check whether database relationships prevent removal.";
                    $managerError = true;
                } elseif (!sqlsrv_commit($conn)) {
                    sqlsrv_rollback($conn);
                    $managerMessage = "The court could not be deleted. Please try again.";
                    $managerError = true;
                } else {
                    $managerMessage = "The court, its unused open-play sessions, and unavailable-hour blocks were deleted.";
                }
            }
        }
    }

    /* Add one open-play session. Submit again to create another session. */
    elseif ($managerAction === "create_openplay") {
        $sessionName = trim((string)readValue($_POST, "sessionname"));
        $courtName = trim((string)readValue($_POST, "courtname"));
        $city = trim((string)readValue($_POST, "city"));
        $playDate = trim((string)readValue($_POST, "playdate"));
        $startTime = trim((string)readValue($_POST, "starttime"));
        $endTime = trim((string)readValue($_POST, "endtime"));
        $fee = readValue($_POST, "fee");
        $capacity = readValue($_POST, "playercapacity");

        if (
            $sessionName === "" ||
            $courtName === "" ||
            $city === "" ||
            $playDate === ""
        ) {
            $managerMessage = "Complete the open-play session details.";
            $managerError = true;
        } elseif (
            $startTime >= $endTime ||
            !is_numeric($fee) ||
            !is_numeric($capacity) ||
            (float)$fee < 0 ||
            (int)$capacity < 1
        ) {
            $managerMessage = "Check the session times, fee, and player capacity.";
            $managerError = true;
        } else {
            $courtSQL = "SELECT courtname
                         FROM dbo.Courts
                         WHERE courtname = " . sqlText($courtName) . "
                           AND city = " . sqlText($city) . "
                           AND HostEmail = " . sqlText($hostEmail) . "
                           AND availability = 'Available'";

            $courtResult = sqlsrv_query($conn, $courtSQL);

            if ($courtResult === false) {
                $managerMessage = "The court could not be checked.";
                $managerError = true;
            } else {
                $court = sqlsrv_fetch_array($courtResult, SQLSRV_FETCH_ASSOC);

                if ($court === false) {
                    $managerMessage = "Choose one of your available courts for this session.";
                    $managerError = true;
                } else {
                    $imagePath = uploadManagerImage(
                        readValue($_FILES, "openplay_image"),
                        "openplay",
                        "session"
                    );

                    if ($imagePath === false) {
                        $managerMessage = "Upload a JPG, PNG, GIF, or WebP image under 5 MB.";
                        $managerError = true;
                    } else {
                        $sql = "INSERT INTO dbo.HostOpenPlaySessions
                                (HostEmail, SessionName, CourtName, City, PlayDate,
                                 StartTime, EndTime, Fee, PlayerCapacity, ImagePath)
                                VALUES (" .
                                    sqlText($hostEmail) . ", " .
                                    sqlText($sessionName) . ", " .
                                    sqlText($courtName) . ", " .
                                    sqlText($city) . ", " .
                                    sqlText($playDate) . ", " .
                                    sqlText($startTime) . ", " .
                                    sqlText($endTime) . ", " .
                                    sqlDecimal($fee) . ", " .
                                    sqlInteger($capacity) . ", " .
                                    sqlText($imagePath) .
                                ")";

                        $result = sqlsrv_query($conn, $sql);

                        if ($result === false) {
                            if ($imagePath !== "") {
                                $savedImage = __DIR__ . DIRECTORY_SEPARATOR .
                                    str_replace("/", DIRECTORY_SEPARATOR, $imagePath);

                                if (is_file($savedImage)) {
                                    unlink($savedImage);
                                }
                            }

                            $managerMessage = "The open-play session could not be created.";
                            $managerError = true;
                        } else {
                            $managerMessage = "The open-play session was created. Submit the form again to add another.";
                        }
                    }
                }
            }
        }
    }

    /* Update an existing open-play session and keep its current image if none is selected. */
    elseif ($managerAction === "update_openplay") {
        $sessionID = filter_var(
            readValue($_POST, "sessionid"),
            FILTER_VALIDATE_INT
        );
        $sessionName = trim((string)readValue($_POST, "sessionname"));
        $playDate = trim((string)readValue($_POST, "playdate"));
        $startTime = trim((string)readValue($_POST, "starttime"));
        $endTime = trim((string)readValue($_POST, "endtime"));
        $fee = readValue($_POST, "fee");
        $capacity = readValue($_POST, "playercapacity");
        $isActive = (string)readValue($_POST, "isactive");

        if (!$sessionID || $sessionName === "" || $playDate === "") {
            $managerMessage = "Enter the session name, date, and a valid session.";
            $managerError = true;
        } elseif (
            $startTime >= $endTime ||
            !is_numeric($fee) ||
            !is_numeric($capacity) ||
            (float)$fee < 0 ||
            (int)$capacity < 1
        ) {
            $managerMessage = "Check the session times, fee, and player capacity.";
            $managerError = true;
        } elseif ($isActive !== "0" && $isActive !== "1") {
            $managerMessage = "Choose whether the session is active or paused.";
            $managerError = true;
        } else {
            $imagePath = uploadManagerImage(
                readValue($_FILES, "openplay_image"),
                "openplay",
                "session"
            );

            if ($imagePath === false) {
                $managerMessage = "Upload a JPG, PNG, GIF, or WebP image under 5 MB.";
                $managerError = true;
            } else {
                $imageSQL = "";

                if ($imagePath !== "") {
                    $imageSQL = "ImagePath = " . sqlText($imagePath) . ", ";
                }

                $sql = "UPDATE dbo.HostOpenPlaySessions
                        SET SessionName = " . sqlText($sessionName) . ",
                            PlayDate = " . sqlText($playDate) . ",
                            StartTime = " . sqlText($startTime) . ",
                            EndTime = " . sqlText($endTime) . ",
                            Fee = " . sqlDecimal($fee) . ",
                            PlayerCapacity = " . sqlInteger($capacity) . ",
                            " . $imageSQL . "
                            IsActive = " . sqlInteger($isActive) . "
                        WHERE SessionID = " . sqlInteger($sessionID) . "
                          AND HostEmail = " . sqlText($hostEmail);

                $result = sqlsrv_query($conn, $sql);

                if ($result === false) {
                    if ($imagePath !== "") {
                        $savedImage = __DIR__ . DIRECTORY_SEPARATOR .
                            str_replace("/", DIRECTORY_SEPARATOR, $imagePath);

                        if (is_file($savedImage)) {
                            unlink($savedImage);
                        }
                    }

                    $managerMessage = "The open-play session could not be updated.";
                    $managerError = true;
                } else {
                    $managerMessage = "The open-play session was updated.";
                }
            }
        }
    }

    /* Delete an open-play session owned by this host. */
    elseif ($managerAction === "delete_openplay") {
        $sessionID = filter_var(
            readValue($_POST, "sessionid"),
            FILTER_VALIDATE_INT
        );

        if (!$sessionID) {
            $managerMessage = "Choose a valid session to delete.";
            $managerError = true;
        } else {
            $sql = "DELETE FROM dbo.HostOpenPlaySessions
                    WHERE SessionID = " . sqlInteger($sessionID) . "
                      AND HostEmail = " . sqlText($hostEmail);

            $result = sqlsrv_query($conn, $sql);

            if ($result === false) {
                $managerMessage = "The session could not be deleted. It may already have player bookings.";
                $managerError = true;
            } else {
                $managerMessage = "The open-play session was deleted.";
            }
        }
    }

    /* Block a time range for a court owned by this host. */
    elseif ($managerAction === "block_hours") {
        $courtName = trim((string)readValue($_POST, "courtname"));
        $city = trim((string)readValue($_POST, "city"));
        $blockDate = trim((string)readValue($_POST, "blockdate"));
        $startTime = trim((string)readValue($_POST, "starttime"));
        $endTime = trim((string)readValue($_POST, "endtime"));
        $reason = trim((string)readValue($_POST, "blockreason"));

        if (
            $courtName === "" ||
            $city === "" ||
            $blockDate === "" ||
            $reason === ""
        ) {
            $managerMessage = "Complete the court, date, time range, and reason.";
            $managerError = true;
        } elseif ($startTime >= $endTime) {
            $managerMessage = "The unavailable-hours end time must be after its start time.";
            $managerError = true;
        } else {
            $courtSQL = "SELECT courtname
                         FROM dbo.Courts
                         WHERE courtname = " . sqlText($courtName) . "
                           AND city = " . sqlText($city) . "
                           AND HostEmail = " . sqlText($hostEmail);

            $courtResult = sqlsrv_query($conn, $courtSQL);

            if ($courtResult === false) {
                $managerMessage = "The court could not be checked.";
                $managerError = true;
            } elseif (sqlsrv_fetch_array($courtResult, SQLSRV_FETCH_ASSOC) === false) {
                $managerMessage = "That court is not assigned to your host account.";
                $managerError = true;
            } else {
                $sql = "INSERT INTO dbo.CourtUnavailableHours
                        (HostEmail, CourtName, City, BlockDate, StartTime,
                         EndTime, BlockReason)
                        VALUES (" .
                            sqlText($hostEmail) . ", " .
                            sqlText($courtName) . ", " .
                            sqlText($city) . ", " .
                            sqlText($blockDate) . ", " .
                            sqlText($startTime) . ", " .
                            sqlText($endTime) . ", " .
                            sqlText($reason) .
                        ")";

                $result = sqlsrv_query($conn, $sql);

                if ($result === false) {
                    $managerMessage = "The unavailable hours could not be saved.";
                    $managerError = true;
                } else {
                    $managerMessage = "The court hours were marked unavailable.";
                }
            }
        }
    }

    /* Remove one unavailable-hours block owned by this host. */
    elseif ($managerAction === "remove_block") {
        $blockID = filter_var(
            readValue($_POST, "blockid"),
            FILTER_VALIDATE_INT
        );

        if (!$blockID) {
            $managerMessage = "Choose a valid unavailable-hours block.";
            $managerError = true;
        } else {
            $sql = "DELETE FROM dbo.CourtUnavailableHours
                    WHERE BlockID = " . sqlInteger($blockID) . "
                      AND HostEmail = " . sqlText($hostEmail);

            $result = sqlsrv_query($conn, $sql);

            if ($result === false) {
                $managerMessage = "The unavailable-hours block could not be removed.";
                $managerError = true;
            } else {
                $managerMessage = "The unavailable-hours block was removed.";
            }
        }
    }
}

/* Load courts owned by this host. */
$courtRows = [];

$courtSQL = "SELECT courtname, city, price, guest_capacity, image_path,
                    availability,
                    CONVERT(VARCHAR(5), opening_time, 108) AS OpeningTimeText,
                    CONVERT(VARCHAR(5), closing_time, 108) AS ClosingTimeText
             FROM dbo.Courts
             WHERE HostEmail = " . sqlText($hostEmail) . "
             ORDER BY courtname";

$courtResult = sqlsrv_query($conn, $courtSQL);

if ($courtResult === false) {
    die(print_r(sqlsrv_errors(), true));
}

while ($court = sqlsrv_fetch_array($courtResult, SQLSRV_FETCH_ASSOC)) {
    $courtRows[] = $court;
}

/* Load all open-play sessions belonging to this host. */
$sessionRows = [];

$sessionSQL = "SELECT SessionID, SessionName, CourtName, City,
                      CONVERT(VARCHAR(10), PlayDate, 23) AS PlayDateText,
                      CONVERT(VARCHAR(5), StartTime, 108) AS StartTimeText,
                      CONVERT(VARCHAR(5), EndTime, 108) AS EndTimeText,
                      Fee, PlayerCapacity, ImagePath, IsActive
               FROM dbo.HostOpenPlaySessions
               WHERE HostEmail = " . sqlText($hostEmail) . "
               ORDER BY PlayDate DESC, StartTime";

$sessionResult = sqlsrv_query($conn, $sessionSQL);

if ($sessionResult === false) {
    die(print_r(sqlsrv_errors(), true));
}

while ($session = sqlsrv_fetch_array($sessionResult, SQLSRV_FETCH_ASSOC)) {
    $sessionRows[] = $session;
}

/* Load the roster and reserved slot count for each session. */
$openPlayRosterBySession = [];
$openPlaySlotCountBySession = [];
$openPlayRosterError = false;

$rosterSQL = "SELECT b.SessionID, b.PlayerName, b.PlayerEmail,
                     COUNT(*) AS SlotsReserved,
                     MIN(b.CreatedAt) AS JoinedAt
              FROM dbo.OpenPlayBookings AS b
              INNER JOIN dbo.HostOpenPlaySessions AS s
                  ON b.SessionID = s.SessionID
              WHERE s.HostEmail = " . sqlText($hostEmail) . "
                AND b.BookingStatus <> 'Cancelled'
              GROUP BY b.SessionID, b.PlayerName, b.PlayerEmail
              ORDER BY b.SessionID, b.PlayerName";

$rosterResult = sqlsrv_query($conn, $rosterSQL);

if ($rosterResult === false) {
    $openPlayRosterError = true;
} else {
    while ($roster = sqlsrv_fetch_array($rosterResult, SQLSRV_FETCH_ASSOC)) {
        $rosterSessionID = (int)$roster["SessionID"];
        $reservedSlots = (int)$roster["SlotsReserved"];

        if (!isset($openPlayRosterBySession[$rosterSessionID])) {
            $openPlayRosterBySession[$rosterSessionID] = [];
            $openPlaySlotCountBySession[$rosterSessionID] = 0;
        }

        $openPlayRosterBySession[$rosterSessionID][] = $roster;
        $openPlaySlotCountBySession[$rosterSessionID] += $reservedSlots;
    }

    sqlsrv_free_stmt($rosterResult);
}

/* Load blocked hours for this host's courts. */
$blockRows = [];

$blockSQL = "SELECT BlockID, CourtName, City,
                    CONVERT(VARCHAR(10), BlockDate, 23) AS BlockDateText,
                    CONVERT(VARCHAR(5), StartTime, 108) AS StartTimeText,
                    CONVERT(VARCHAR(5), EndTime, 108) AS EndTimeText,
                    BlockReason
             FROM dbo.CourtUnavailableHours
             WHERE HostEmail = " . sqlText($hostEmail) . "
             ORDER BY BlockDate DESC, StartTime";

$blockResult = sqlsrv_query($conn, $blockSQL);

if ($blockResult === false) {
    die(print_r(sqlsrv_errors(), true));
}

while ($block = sqlsrv_fetch_array($blockResult, SQLSRV_FETCH_ASSOC)) {
    $blockRows[] = $block;
}

/* Load recent court bookings for this host's listings. */
$courtBookingRows = [];

$courtBookingSQL = "SELECT TOP 20 b.CourtName, b.City, b.PlayerName, b.PlayerEmail,
                           CONVERT(VARCHAR(10), b.BookingDate, 23) AS BookingDateText,
                           CONVERT(VARCHAR(5), b.StartTime, 108) AS StartTimeText,
                           b.HourlyRate
                    FROM dbo.CourtBookings AS b
                    INNER JOIN dbo.Courts AS c
                        ON b.CourtName = c.courtname
                       AND b.City = c.city
                    WHERE c.HostEmail = " . sqlText($hostEmail) . "
                    ORDER BY b.BookingDate DESC, b.StartTime DESC";

$courtBookingResult = sqlsrv_query($conn, $courtBookingSQL);

if ($courtBookingResult === false) {
    die(print_r(sqlsrv_errors(), true));
}

while ($booking = sqlsrv_fetch_array($courtBookingResult, SQLSRV_FETCH_ASSOC)) {
    $courtBookingRows[] = $booking;
}

/* Count active sessions for the dashboard summary card. */
$activeSessionCount = 0;

foreach ($sessionRows as $session) {
    if ((int)$session["IsActive"] === 1) {
        $activeSessionCount++;
    }
}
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
            <a class="nav-link" href="court.php">All courts</a>
        </nav>

        <p class="manager-account">
            <i class="fa-regular fa-user" aria-hidden="true"></i>
            <?php echo htmlspecialchars($hostName, ENT_QUOTES, "UTF-8"); ?>
            <a class="btn btn-outline-primary btn-sm" href="logout.php">Log out</a>
        </p>
    </header>

    <main class="manager-page">
        <?php if ($managerMessage !== "") { ?>
            <?php if ($managerError) { ?>
                <section class="alert alert-danger" role="alert">
                    <?php echo htmlspecialchars($managerMessage, ENT_QUOTES, "UTF-8"); ?>
                </section>
            <?php } else { ?>
                <section class="alert alert-success" role="status">
                    <?php echo htmlspecialchars($managerMessage, ENT_QUOTES, "UTF-8"); ?>
                </section>
            <?php } ?>
        <?php } ?>

        <section class="manager-welcome" id="overview">
            <p class="manager-eyebrow">PADDLE PETAL FOR HOSTS</p>
            <h1>Welcome, <?php echo htmlspecialchars($hostFirstName, ENT_QUOTES, "UTF-8"); ?>.</h1>
            <p>Manage your pickleball courts, open-play sessions, unavailable hours, and bookings.</p>
        </section>

        <section class="row g-3 manager-statistics" aria-label="Dashboard summary">
            <section class="col-12 col-md-4">
                <article class="card manager-stat-card h-100">
                    <section class="card-body">
                        <p class="manager-stat-label">Court rentals</p>
                        <p class="manager-stat-number"><?php echo count($courtRows); ?></p>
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
                        <p class="manager-stat-number"><?php echo count($courtBookingRows); ?></p>
                        <p class="manager-stat-note">Recent bookings for your courts</p>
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
                        Available slots per time
                        <input name="guest_capacity" type="number" min="1" step="1" required>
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
                        <small>JPG, PNG, GIF, or WebP; maximum 5 MB.</small>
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
                <?php if (count($courtRows) > 0) { ?>
                    <?php foreach ($courtRows as $court) { ?>
                        <?php
                        $currentCourtImage = trim((string)readValue($court, "image_path"));
                        $courtTitle = (string)readValue($court, "courtname");
                        $courtCity = (string)readValue($court, "city");
                        $courtPrice = (float)readValue($court, "price", 0);
                        $courtCapacity = (int)readValue($court, "guest_capacity", 0);
                        $courtAvailability = (string)readValue($court, "availability", "Unavailable");
                        ?>

                        <article class="manager-listing-card">
                            <header class="manager-listing-heading">
                                <section>
                                    <h3><?php echo htmlspecialchars($courtTitle, ENT_QUOTES, "UTF-8"); ?></h3>
                                    <p><?php echo htmlspecialchars($courtCity, ENT_QUOTES, "UTF-8"); ?></p>
                                    <p>
                                        Operating hours:
                                        <?php
                                        if (
                                            $court["OpeningTimeText"] !== "" &&
                                            $court["ClosingTimeText"] !== ""
                                        ) {
                                            echo htmlspecialchars($court["OpeningTimeText"], ENT_QUOTES, "UTF-8") .
                                                "–" .
                                                htmlspecialchars($court["ClosingTimeText"], ENT_QUOTES, "UTF-8");
                                        } else {
                                            echo "Not set";
                                        }
                                        ?>
                                    </p>
                                </section>

                                <p class="manager-status">
                                    <?php echo htmlspecialchars($courtAvailability, ENT_QUOTES, "UTF-8"); ?>
                                </p>
                            </header>

                            <form class="manager-court-editor" action="manager.php#court-rentals" method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="manager_action" value="update_court">
                                <input type="hidden" name="courtname" value="<?php echo htmlspecialchars($courtTitle, ENT_QUOTES, "UTF-8"); ?>">
                                <input type="hidden" name="city" value="<?php echo htmlspecialchars($courtCity, ENT_QUOTES, "UTF-8"); ?>">

                                <section class="manager-court-fields manager-form-grid">
                                    <label>
                                        Price per hour
                                        <input name="price" type="number" min="0" step="0.01" value="<?php echo htmlspecialchars((string)$courtPrice, ENT_QUOTES, "UTF-8"); ?>" data-preview-price required>
                                    </label>

                                    <label>
                                        Slots per time
                                        <input name="guest_capacity" type="number" min="1" step="1" value="<?php echo $courtCapacity; ?>" data-preview-capacity required>
                                    </label>

                                    <label>
                                        Opening time
                                        <input name="opening_time" type="time" value="<?php echo htmlspecialchars((string)$court["OpeningTimeText"], ENT_QUOTES, "UTF-8"); ?>" required>
                                    </label>

                                    <label>
                                        Closing time
                                        <input name="closing_time" type="time" value="<?php echo htmlspecialchars((string)$court["ClosingTimeText"], ENT_QUOTES, "UTF-8"); ?>" required>
                                    </label>

                                    <label>
                                        Listing status
                                        <select name="availability" data-preview-status-select required>
                                            <option value="Available" <?php if ($courtAvailability === "Available") { echo "selected"; } ?>>Available</option>
                                            <option value="Unavailable" <?php if ($courtAvailability === "Unavailable") { echo "selected"; } ?>>Unavailable</option>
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
                                        <small>JPG, PNG, GIF, or WebP; maximum 5 MB.</small>
                                    </label>

                                    <button class="manager-button manager-field-wide" type="submit">
                                        Save court changes
                                    </button>
                                </section>

                                <aside class="manager-booking-preview" aria-label="Court card preview">
                                    <header class="manager-preview-heading">
                                        <strong>Court booking preview</strong>
                                        <span class="manager-status" data-preview-status>
                                            <?php echo htmlspecialchars($courtAvailability, ENT_QUOTES, "UTF-8"); ?>
                                        </span>
                                    </header>

                                    <div class="manager-preview-image">
                                        <?php if ($currentCourtImage !== "") { ?>
                                            <img src="<?php echo htmlspecialchars($currentCourtImage, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars($courtTitle, ENT_QUOTES, "UTF-8"); ?>" data-preview-image>
                                            <div class="manager-preview-placeholder" data-preview-placeholder hidden>Court photo preview</div>
                                        <?php } else { ?>
                                            <img src="" alt="<?php echo htmlspecialchars($courtTitle, ENT_QUOTES, "UTF-8"); ?>" data-preview-image hidden>
                                            <div class="manager-preview-placeholder" data-preview-placeholder>Choose a court photo to preview it</div>
                                        <?php } ?>
                                    </div>

                                    <section class="manager-preview-details">
                                        <h4><?php echo htmlspecialchars($courtTitle, ENT_QUOTES, "UTF-8"); ?></h4>
                                        <p>
                                            <span><?php echo htmlspecialchars($courtCity, ENT_QUOTES, "UTF-8"); ?></span>
                                            ·
                                            <span data-preview-capacity><?php echo $courtCapacity; ?></span>
                                            slots
                                        </p>
                                        <p class="manager-preview-price">
                                            Starts at
                                            <strong data-preview-price>₱<?php echo number_format($courtPrice, 2); ?> / hr</strong>
                                        </p>
                                        <p class="manager-preview-availability">
                                            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                            <span data-preview-status-text><?php echo htmlspecialchars($courtAvailability, ENT_QUOTES, "UTF-8"); ?></span>
                                        </p>
                                    </section>
                                </aside>
                            </form>

                            <form action="manager.php#court-rentals" method="POST" onsubmit="return confirm('Delete this court listing? Courts with booking history cannot be deleted.');">
                                <input type="hidden" name="manager_action" value="delete_court">
                                <input type="hidden" name="courtname" value="<?php echo htmlspecialchars($courtTitle, ENT_QUOTES, "UTF-8"); ?>">
                                <input type="hidden" name="city" value="<?php echo htmlspecialchars($courtCity, ENT_QUOTES, "UTF-8"); ?>">
                                <button class="manager-remove-button" type="submit">Delete court</button>
                            </form>
                        </article>
                    <?php } ?>
                <?php } else { ?>
                    <section class="manager-empty-state">
                        <h3>No court rentals assigned yet</h3>
                        <p>Add a listing above, or assign an existing court to your host email in the database.</p>
                    </section>
                <?php } ?>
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
                        <small>JPG, PNG, GIF, or WebP; maximum 5 MB.</small>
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
                <?php if (count($sessionRows) > 0) { ?>
                    <?php foreach ($sessionRows as $session) { ?>
                        <?php
                        $sessionID = (int)$session["SessionID"];
                        $sessionRoster = readValue($openPlayRosterBySession, $sessionID, []);
                        $sessionReservedSlots = (int)readValue($openPlaySlotCountBySession, $sessionID, 0);
                        $sessionImagePath = trim((string)readValue($session, "ImagePath"));
                        ?>

                        <article class="manager-listing-card">
                            <header class="manager-listing-heading">
                                <section>
                                    <h3><?php echo htmlspecialchars($session["SessionName"], ENT_QUOTES, "UTF-8"); ?></h3>
                                    <p>
                                        <?php echo htmlspecialchars($session["CourtName"], ENT_QUOTES, "UTF-8"); ?>,
                                        <?php echo htmlspecialchars($session["City"], ENT_QUOTES, "UTF-8"); ?>
                                    </p>
                                </section>

                                <p class="manager-status">
                                    <?php echo (int)$session["IsActive"] === 1 ? "Active" : "Paused"; ?>
                                </p>
                            </header>

                            <p class="text-secondary">
                                <?php echo htmlspecialchars($session["PlayDateText"], ENT_QUOTES, "UTF-8"); ?>
                                ·
                                <?php echo htmlspecialchars($session["StartTimeText"], ENT_QUOTES, "UTF-8"); ?>
                                –<?php echo htmlspecialchars($session["EndTimeText"], ENT_QUOTES, "UTF-8"); ?>
                            </p>

                            <p class="manager-status">
                                <?php echo $sessionReservedSlots; ?> /
                                <?php echo (int)$session["PlayerCapacity"]; ?> slots reserved
                            </p>

                            <form class="manager-form-grid manager-session-image-editor" action="manager.php#open-play" method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="manager_action" value="update_openplay">
                                <input type="hidden" name="sessionid" value="<?php echo $sessionID; ?>">

                                <label class="manager-field-wide">
                                    Session name
                                    <input name="sessionname" type="text" value="<?php echo htmlspecialchars($session["SessionName"], ENT_QUOTES, "UTF-8"); ?>" required>
                                </label>

                                <label>
                                    Date
                                    <input name="playdate" type="date" value="<?php echo htmlspecialchars($session["PlayDateText"], ENT_QUOTES, "UTF-8"); ?>" required>
                                </label>

                                <label>
                                    Start time
                                    <input name="starttime" type="time" value="<?php echo htmlspecialchars($session["StartTimeText"], ENT_QUOTES, "UTF-8"); ?>" required>
                                </label>

                                <label>
                                    End time
                                    <input name="endtime" type="time" value="<?php echo htmlspecialchars($session["EndTimeText"], ENT_QUOTES, "UTF-8"); ?>" required>
                                </label>

                                <label>
                                    Fee per player
                                    <input name="fee" type="number" min="0" step="0.01" value="<?php echo htmlspecialchars((string)$session["Fee"], ENT_QUOTES, "UTF-8"); ?>" required>
                                </label>

                                <label>
                                    Player capacity
                                    <input name="playercapacity" type="number" min="1" step="1" value="<?php echo (int)$session["PlayerCapacity"]; ?>" required>
                                </label>

                                <label>
                                    Session status
                                    <select name="isactive" required>
                                        <option value="1" <?php if ((int)$session["IsActive"] === 1) { echo "selected"; } ?>>Active</option>
                                        <option value="0" <?php if ((int)$session["IsActive"] === 0) { echo "selected"; } ?>>Paused</option>
                                    </select>
                                </label>

                                <figure class="manager-preview-image manager-field-wide mb-0">
                                    <?php if ($sessionImagePath !== "") { ?>
                                        <img src="<?php echo htmlspecialchars($sessionImagePath, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars($session["SessionName"], ENT_QUOTES, "UTF-8"); ?>" data-session-preview-image>
                                        <div class="manager-preview-placeholder" data-session-preview-placeholder hidden>Select an image to preview it here</div>
                                    <?php } else { ?>
                                        <img src="" alt="Open-play image preview" data-session-preview-image hidden>
                                        <div class="manager-preview-placeholder" data-session-preview-placeholder>Select an image to preview it here</div>
                                    <?php } ?>
                                </figure>

                                <label class="manager-image-upload-field manager-field-wide">
                                    Session image
                                    <span class="manager-image-upload-button">
                                        <i class="fa-solid fa-camera" aria-hidden="true"></i>
                                        Change image
                                    </span>
                                    <input class="manager-image-input" name="openplay_image" type="file" accept=".jpg,.jpeg,.png,.gif,.webp" data-session-image-file>
                                    <small data-session-image-filename>No new image selected. The current photo will be kept.</small>
                                    <small>JPG, PNG, GIF, or WebP; maximum 5 MB.</small>
                                </label>

                                <button class="manager-button manager-field-wide" type="submit">
                                    Save session changes
                                </button>
                            </form>

                            <form action="manager.php#open-play" method="POST" onsubmit="return confirm('Delete this open-play session?');">
                                <input type="hidden" name="manager_action" value="delete_openplay">
                                <input type="hidden" name="sessionid" value="<?php echo $sessionID; ?>">
                                <button class="manager-remove-button" type="submit">Delete session</button>
                            </form>

                            <section class="mt-4">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <h4 class="h5 fw-bold mb-0">Player roster</h4>
                                    <span class="manager-status"><?php echo count($sessionRoster); ?> players</span>
                                </div>

                                <?php if ($openPlayRosterError) { ?>
                                    <p class="text-danger mt-3 mb-0">
                                        The roster could not be loaded. Confirm that OpenPlayBookings has a SessionID column.
                                    </p>
                                <?php } elseif (count($sessionRoster) === 0) { ?>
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
                                                <?php foreach ($sessionRoster as $rosterPlayer) { ?>
                                                    <?php
                                                    $joinedValue = $rosterPlayer["JoinedAt"];
                                                    $joinedText = "";

                                                    if ($joinedValue instanceof DateTimeInterface) {
                                                        $joinedText = $joinedValue->format("M j, Y g:i A");
                                                    } elseif (!empty($joinedValue)) {
                                                        $joinedTimestamp = strtotime((string)$joinedValue);

                                                        if ($joinedTimestamp !== false) {
                                                            $joinedText = date("M j, Y g:i A", $joinedTimestamp);
                                                        }
                                                    }
                                                    ?>
                                                    <tr>
                                                        <td><?php echo htmlspecialchars($rosterPlayer["PlayerName"], ENT_QUOTES, "UTF-8"); ?></td>
                                                        <td><?php echo htmlspecialchars($rosterPlayer["PlayerEmail"], ENT_QUOTES, "UTF-8"); ?></td>
                                                        <td><?php echo (int)$rosterPlayer["SlotsReserved"]; ?></td>
                                                        <td><?php echo htmlspecialchars($joinedText, ENT_QUOTES, "UTF-8"); ?></td>
                                                    </tr>
                                                <?php } ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php } ?>
                            </section>
                        </article>
                    <?php } ?>
                <?php } else { ?>
                    <section class="manager-empty-state">
                        <h3>No open-play sessions yet</h3>
                        <p>Use the form above to create one. Submit it again to add more sessions.</p>
                    </section>
                <?php } ?>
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

                <form class="manager-form-grid" action="manager.php#unavailable-hours" method="POST">
                    <input type="hidden" name="manager_action" value="block_hours">

                    <label>
                        Court name
                        <input name="courtname" type="text" required>
                    </label>

                    <label>
                        City
                        <input name="city" type="text" required>
                    </label>

                    <label>
                        Date
                        <input name="blockdate" type="date" required>
                    </label>

                    <label>
                        Start time
                        <input name="starttime" type="time" required>
                    </label>

                    <label>
                        End time
                        <input name="endtime" type="time" required>
                    </label>

                    <label class="manager-field-wide">
                        Reason
                        <input name="blockreason" type="text" placeholder="Maintenance, holiday, or other closure" required>
                    </label>

                    <button class="manager-button manager-field-wide" type="submit">
                        Block these hours
                    </button>
                </form>
            </section>

            <section class="manager-block-list">
                <h3>Saved unavailable hours</h3>

                <?php if (count($blockRows) > 0) { ?>
                    <?php foreach ($blockRows as $block) { ?>
                        <article class="manager-block-row">
                            <section>
                                <h4>
                                    <?php echo htmlspecialchars($block["CourtName"], ENT_QUOTES, "UTF-8"); ?>
                                    ·
                                    <?php echo htmlspecialchars($block["City"], ENT_QUOTES, "UTF-8"); ?>
                                </h4>
                                <p>
                                    <?php echo htmlspecialchars($block["BlockDateText"], ENT_QUOTES, "UTF-8"); ?>,
                                    <?php echo htmlspecialchars($block["StartTimeText"], ENT_QUOTES, "UTF-8"); ?>–<?php echo htmlspecialchars($block["EndTimeText"], ENT_QUOTES, "UTF-8"); ?>
                                </p>
                                <p><?php echo htmlspecialchars($block["BlockReason"], ENT_QUOTES, "UTF-8"); ?></p>
                            </section>

                            <form action="manager.php#unavailable-hours" method="POST">
                                <input type="hidden" name="manager_action" value="remove_block">
                                <input type="hidden" name="blockid" value="<?php echo (int)$block["BlockID"]; ?>">
                                <button class="manager-remove-button" type="submit">Remove block</button>
                            </form>
                        </article>
                    <?php } ?>
                <?php } else { ?>
                    <p class="manager-empty-state">No unavailable hours have been added.</p>
                <?php } ?>
            </section>
        </section>

        <section class="manager-panel" id="bookings">
            <header class="manager-panel-heading">
                <section>
                    <p class="manager-eyebrow">BOOKING MONITOR</p>
                    <h2>Recent court bookings</h2>
                    <p>Recent reservations made on courts assigned to your host account.</p>
                </section>
            </header>

            <?php if (count($courtBookingRows) > 0) { ?>
                <?php foreach ($courtBookingRows as $booking) { ?>
                    <article class="manager-booking-row">
                        <section>
                            <h3><?php echo htmlspecialchars($booking["CourtName"], ENT_QUOTES, "UTF-8"); ?></h3>
                            <p><?php echo htmlspecialchars($booking["City"], ENT_QUOTES, "UTF-8"); ?></p>
                            <p>
                                <?php echo htmlspecialchars($booking["PlayerName"], ENT_QUOTES, "UTF-8"); ?>
                                ·
                                <?php echo htmlspecialchars($booking["PlayerEmail"], ENT_QUOTES, "UTF-8"); ?>
                            </p>
                        </section>

                        <section class="manager-booking-time">
                            <p><?php echo htmlspecialchars($booking["BookingDateText"], ENT_QUOTES, "UTF-8"); ?></p>
                            <p><?php echo htmlspecialchars($booking["StartTimeText"], ENT_QUOTES, "UTF-8"); ?></p>
                        </section>

                        <strong>₱<?php echo htmlspecialchars((string)$booking["HourlyRate"], ENT_QUOTES, "UTF-8"); ?></strong>
                    </article>
                <?php } ?>
            <?php } else { ?>
                <section class="manager-empty-state">
                    <h3>No court bookings yet</h3>
                    <p>Bookings for your court rentals will appear here.</p>
                </section>
            <?php } ?>
        </section>

        <footer class="manager-footer">
            <p>© 2026 Paddle Petal. All rights reserved.</p>
        </footer>
    </main>

    <script>
        /* Keep the court preview in sync with the edit form. */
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
                previewCapacity.textContent = capacityInput.value || "0";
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

        /* Preview an open-play image before the form is submitted. */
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
    </script>
</body>
</html>