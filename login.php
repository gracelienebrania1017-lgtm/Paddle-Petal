<?php
// Starts the session so account information can be saved after login.
session_start();

/* Escapes text before placing it into an SQL Server string literal. */
function sqlLiteralText($value)
{
    if ($value === null) {
        return "NULL";
    }

    $value = str_replace("\0", "", (string)$value);
    return "N'" . str_replace("'", "''", $value) . "'";
}

// Sends direct visits back to the login form.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: login.html");
    exit;
}

// Reads the values submitted by the login form.
$accountrole = strtolower(trim($_POST["accountrole"] ?? ""));
$loginemail = trim($_POST["loginemail"] ?? "");
$loginpassword = $_POST["loginpassword"] ?? "";

// Redirects to the login form if a required value is missing.
if ($accountrole === "" || $loginemail === "" || $loginpassword === "") {
    header("Location: login.html?login=failed");
    exit;
}

// Connects to the PADDLE PETAL SQL Server database.
$serverName = "BRANIA\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "PADDLE PETAL",
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);

// Shows the login error modal if the database cannot be reached.
if ($conn === false) {
    header("Location: login.html?login=error");
    exit;
}

// Looks up the account by email and selected account type.
$sql = "
    SELECT TOP 1
        firstname,
        lastname,
        accountrole,
        playeremail,
        playerpassword
    FROM dbo.Users
    WHERE playeremail = " . sqlLiteralText($loginemail) . "
      AND LOWER(accountrole) = LOWER(" . sqlLiteralText($accountrole) . ")
";

$result = sqlsrv_query($conn, $sql);

// Shows the login error modal if the account lookup fails.
if ($result === false) {
    sqlsrv_close($conn);
    header("Location: login.html?login=error");
    exit;
}

// Gets the matching account, if one exists.
$user = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

sqlsrv_free_stmt($result);
sqlsrv_close($conn);

// Checks whether the submitted password matches the saved password.
// Supports password_hash() accounts and existing plain-text accounts.
$passwordMatches = false;

if (is_array($user)) {
    $savedPassword = (string)$user["playerpassword"];

    if (password_verify($loginpassword, $savedPassword)) {
        $passwordMatches = true;
    } elseif (hash_equals($savedPassword, $loginpassword)) {
        $passwordMatches = true;
    }
}

// Redirects back to the login form if the account or password did not match.
if (!is_array($user) || !$passwordMatches) {
    header("Location: login.html?login=failed");
    exit;
}

// Refreshes the session ID after successful authentication.
session_regenerate_id(true);

// Saves the signed-in account details for the other pages.
$_SESSION["accountrole"] = strtolower(trim($user["accountrole"]));
$_SESSION["firstname"] = $user["firstname"];
$_SESSION["lastname"] = $user["lastname"];
$_SESSION["playeremail"] = $user["playeremail"];

// Sends players and hosts to their respective pages.
if ($_SESSION["accountrole"] === "host") {
    header("Location: manager.php");
    exit;
}

header("Location: court.php");
exit;
?>