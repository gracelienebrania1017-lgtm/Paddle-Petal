<?php
// Start the session and prevent the browser from showing cached account controls.
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

/* Escapes text before placing it into an SQL Server string literal. */
function sqlLiteralText($value)
{
    if ($value === null) {
        return "NULL";
    }

    $value = str_replace("\0", "", (string)$value);
    return "N'" . str_replace("'", "''", $value) . "'";
}

$accountRole = strtolower(trim($_SESSION['accountrole'] ?? ""));
$firstname = $_SESSION['firstname'] ?? "";
$lastname = $_SESSION['lastname'] ?? "";
$searchcourts = trim($_POST['searchcourts'] ?? "");

// Public browsing keeps guest controls visible while navigating the catalog.
$publicBrowse = (($_GET['view'] ?? '') === "public");

// A host viewing the signed-in court catalog can see listings but cannot open them.
$hostView = (!$publicBrowse && $accountRole === "host");

// Connect to the Paddle Petal database.
$serverName = "BRANIA\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "PADDLE PETAL",
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);

if ($conn === false) {
    die("The court listings could not be loaded. Check the database connection.");
}

// Search available courts by court name or city.
$searchValue = "%" . $searchcourts . "%";

$sql = "SELECT
            c.courtname,
            c.city,
            c.price,
            c.guest_capacity,
            c.image_path,
            COALESCE(
                NULLIF(
                    LTRIM(RTRIM(ISNULL(u.firstname, '') + ' ' + ISNULL(u.lastname, ''))),
                    ''
                ),
                NULLIF(LTRIM(RTRIM(c.HostEmail)), ''),
                'Court host'
            ) AS HostName
        FROM dbo.Courts AS c
        LEFT JOIN dbo.Users AS u
            ON LOWER(LTRIM(RTRIM(u.playeremail))) =
               LOWER(LTRIM(RTRIM(c.HostEmail)))
        WHERE c.availability = 'Available'
          AND (
                c.courtname LIKE " . sqlLiteralText($searchValue) . "
                OR c.city LIKE " . sqlLiteralText($searchValue) . "
          )
        ORDER BY c.courtname";

$result = sqlsrv_query($conn, $sql);

if ($result === false) {
    die("The court listings could not be loaded.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paddle Petal | Book a Court</title>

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
                <a
                    class="nav-link active"
                    href="<?php echo $publicBrowse ? 'court.php?view=public#courts' : 'court.php#courts'; ?>"
                    aria-current="page"
                >Book a court</a>
                <a
                    class="nav-link"
                    href="<?php echo $publicBrowse ? 'openplay.php?view=public' : 'openplay.php'; ?>"
                >Open play</a>
            </nav>

            <section class="account-controls">
                <?php if (!$publicBrowse && $accountRole === "player") { ?>
                    <a class="profile-display text-decoration-none" href="profile.php" aria-label="Open and edit your profile">
                        <strong class="profile-icon" aria-hidden="true">
                            <i class="fa-regular fa-user"></i>
                        </strong>
                        <p class="profile-name">
                            <?php echo htmlspecialchars(trim($firstname . " " . $lastname), ENT_QUOTES, 'UTF-8'); ?>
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
        <section class="search-area">
            <h1>Find your court</h1>
            <p>Discover available courts and get your next game started.</p>

            <form
                class="court-search"
                action="<?php echo $publicBrowse ? 'court.php?view=public' : 'court.php'; ?>"
                method="POST"
            >
                <i class="fa-solid fa-location-dot search-location-icon" aria-hidden="true"></i>
                <input
                    type="search"
                    name="searchcourts"
                    value="<?php echo htmlspecialchars($searchcourts, ENT_QUOTES, 'UTF-8'); ?>"
                    placeholder="Search city or court name"
                    aria-label="Search city or court name"
                >
                <button type="submit" class="search-button" aria-label="Search courts">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                </button>
            </form>
        </section>

        <section class="court-listing-section" id="courts">
            <header class="listing-heading">
                <section>
                    <p class="listing-eyebrow">PADDLE PETAL COURTS</p>
                    <h2>Available courts</h2>
                    <p>Browse courts ready for your next match.</p>
                </section>

                <p class="results-label">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    Available listings
                </p>
            </header>

            <section class="court-grid" aria-label="Available courts">
                <?php
                $found = false;

                while ($court = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC)) {
                    $found = true;

                    $courtDetailsLink = "court-details.php?courtname="
                        . urlencode($court['courtname'])
                        . "&city="
                        . urlencode($court['city']);
                ?>

                    <?php if ($hostView) { ?>
                        <article class="court-card host-court-card">
                    <?php } else { ?>
                        <a
                            class="court-card court-card-link"
                            href="<?php echo htmlspecialchars($courtDetailsLink, ENT_QUOTES, 'UTF-8'); ?>"
                        >
                    <?php } ?>

                        <figure class="court-image-wrap">
                            <img
                                src="<?php echo htmlspecialchars($court['image_path'], ENT_QUOTES, 'UTF-8'); ?>"
                                alt="<?php echo htmlspecialchars($court['courtname'], ENT_QUOTES, 'UTF-8'); ?>"
                            >
                        </figure>

                        <section class="court-details">
                            <h3><?php echo htmlspecialchars($court['courtname'], ENT_QUOTES, 'UTF-8'); ?></h3>

                            <p class="court-location">
                                <?php echo htmlspecialchars($court['city'], ENT_QUOTES, 'UTF-8'); ?>
                                &bull;
                                <?php echo htmlspecialchars($court['guest_capacity'], ENT_QUOTES, 'UTF-8'); ?> slots per time
                            </p>

                            <p class="court-location">
                                Hosted by
                                <strong><?php echo htmlspecialchars($court['HostName'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            </p>

                            <p class="court-price">
                                <small>Starts at</small>
                                <strong>₱<?php echo htmlspecialchars($court['price'], ENT_QUOTES, 'UTF-8'); ?> / hr</strong>
                            </p>

                            <p class="availability-label">
                                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                Available
                            </p>
                        </section>

                    <?php if ($hostView) { ?>
                        </article>
                    <?php } else { ?>
                        </a>
                    <?php } ?>

                <?php
                }

                if (!$found) {
                    echo "<section class='no-results'><h3>No available courts found</h3><p>Try searching another city or court name.</p></section>";
                }
                ?>
            </section>
        </section>
    </main>

    <footer class="court-footer">
        <p>© 2026 Paddle Petal. All rights reserved.</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>