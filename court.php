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
$searchcourts = "";
if ($_POST) {
    $loginemail = $_POST['loginemail'];
    $loginpassword = $_POST['loginpassword'];
    $searchcourts = $_POST['searchcourts'];
}


$hidden = '<input type="hidden" name="loginemail" value="' . $loginemail . '">
           <input type="hidden" name="loginpassword" value="' . $loginpassword . '">';


$sqlLogin = "SELECT * FROM dbo.Users WHERE playeremail = '$loginemail' AND playerpassword = '$loginpassword'";
$ansLogin = sqlsrv_query($conn, $sqlLogin);
$user = sqlsrv_fetch_array($ansLogin);

$accountRole = "";
$firstname = "";
$lastname = "";
if ($user != null) {
    $accountRole = strtolower($user['accountrole']);
    $firstname = $user['firstname'];
    $lastname = $user['lastname'];
}


$sql = "SELECT * FROM dbo.Courts
        WHERE availability = 'Available'
          AND (courtname LIKE '%$searchcourts%' OR city LIKE '%$searchcourts%')
        ORDER BY courtname";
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
    <title>Paddle Petal | Book a Court</title>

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
                <?php if ($accountRole == "player") { ?>
                    <form class="link-form" action="profile.php" method="POST">
                        <?php echo $hidden; ?>
                        <button class="profile-display text-decoration-none link-button" type="submit" aria-label="Open and edit your profile">
                            <strong class="profile-icon" aria-hidden="true">
                                <i class="fa-regular fa-user"></i>
                            </strong>
                            <p class="profile-name"><?php echo $firstname . " " . $lastname; ?></p>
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
        <section class="search-area">
            <h1>Find your court</h1>
            <p>Discover available courts and get your next game started.</p>

            <form class="court-search" action="court.php" method="POST">
                <?php echo $hidden; ?>
                <i class="fa-solid fa-location-dot search-location-icon" aria-hidden="true"></i>
                <input
                    type="search"
                    name="searchcourts"
                    value="<?php echo $searchcourts; ?>"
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
                $courtsfound = 0;

                while ($court = sqlsrv_fetch_array($result)) {
                    $courtsfound = $courtsfound + 1;


                    $hostemail = $court['HostEmail'];
                    $sqlHost = "SELECT firstname, lastname FROM dbo.Users WHERE playeremail = '$hostemail'";
                    $ansHost = sqlsrv_query($conn, $sqlHost);
                    $HOST = sqlsrv_fetch_array($ansHost);
                    $hostName = "Court host";
                    if ($HOST != null) {
                        $hostName = $HOST['firstname'] . " " . $HOST['lastname'];
                    }


                    $cardInside = '<figure class="court-image-wrap">
                            <img src="' . $court['image_path'] . '" alt="' . $court['courtname'] . '">
                        </figure>

                        <section class="court-details">
                            <h3>' . $court['courtname'] . '</h3>
                            <p class="court-location">' . $court['city'] . ' &bull; 1 slot per hour</p>
                            <p class="court-location">Hosted by <strong>' . $hostName . '</strong></p>
                            <p class="court-price">
                                <small>Starts at</small>
                                <strong>&#8369;' . $court['price'] . ' / hr</strong>
                            </p>
                            <p class="availability-label">
                                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                Available
                            </p>
                        </section>';

                    if ($accountRole == "host") {

                        echo '<article class="court-card host-court-card">' . $cardInside . '</article>';
                    } else {

                        echo '<form class="court-card-form" action="court-details.php" method="POST">
                                ' . $hidden . '
                                <input type="hidden" name="courtname" value="' . $court['courtname'] . '">
                                <input type="hidden" name="city" value="' . $court['city'] . '">
                                <input type="hidden" name="bookingdate" value="">
                                <button class="court-card court-card-link link-button" type="submit">' . $cardInside . '</button>
                              </form>';
                    }
                }

                if ($courtsfound == 0) {
                    echo "<section class='no-results'><h3>No available courts found</h3><p>Try searching another city or court name.</p></section>";
                }
                ?>
            </section>
        </section>
    </main>

    <footer class="court-footer">
        <p>&copy; 2026 Paddle Petal. All rights reserved.</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>
