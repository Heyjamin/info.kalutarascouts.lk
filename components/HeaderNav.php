<nav class="navbar navbar-expand-lg navbar-dark bg-success">
    <div class="container-fluid">
        <a class="navbar-brand" href="/">Kalutara Scouts Data Portal</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav"
            aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link" href="/">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/pages/Scout.php">Scouts</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/pages/Leaders.php">Leaders</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/pages/Users.php">Users</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/pages/ScoutGroup.php">Scout Groups</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="#aboutUs">About Us</a>
                </li>
                <?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="/pages/Positions.php">Manage Positions</a>
                    </li>
                <?php endif; ?>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="/pages/UserProfile.php">Profile</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="/pages/Logout.php">Logout</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>