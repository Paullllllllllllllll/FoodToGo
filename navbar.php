<?php
// filepath: c:\xampp\htdocs\Project Po\navbar.php
// Centralized Navbar - Include this file at the top of your page after session_start()

// Initialize currentUser if not exists
if (!isset($_SESSION['currentUser'])) {
    $_SESSION['currentUser'] = null;
}

// Get current cart count
$cartCount = 0;
if (isset($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cartCount += $item['quantity'];
    }
}

// Get current page name
$current_page = basename($_SERVER['PHP_SELF']);

// Determine if we're in Customer directory or root
$in_customer_dir = (strpos($_SERVER['PHP_SELF'], '/Customer/') !== false);
$base_path = $in_customer_dir ? '' : 'Customer/';
$css_path = $in_customer_dir ? '' : 'Customer/';

// Function to check if link is active
function isActive($page, $current_page)
{
    return strtolower($page) === strtolower($current_page) ? 'active' : '';
}
?>

<link rel="stylesheet" href="<?php echo $css_path; ?>menu.css">
<link rel="stylesheet" href="<?php echo $css_path; ?>cart.css">
<link rel="stylesheet" href="<?php echo $css_path; ?>profile.css">
<style>
    .dropdown-message {
        border-top: 1px solid var(--light-gray, #E9ECEF);
        font-weight: 600;
        gap: 10px;
        cursor: pointer;
    }

    .dropdown-message:hover {
        background: rgba(255, 107, 53, 0.08);
        color: var(--primary, #FF6B35);
    }

    .dropdown-message i {
        color: var(--primary, #FF6B35);
        font-size: 1.05em;
    }

    form.search-bar {
        display: flex;
    }
</style>

<header class="header">
    <div class="container">
        <nav class="navbar">
            <a href="#" class="logo">
                <i class="fas fa-utensils logo-icon"></i>
                <div class="logo-text">FOOD<span>-2-GO</span></div>
            </a>

            <ul class="nav-menu" id="navMenu">
                <li class="nav-item"><a href="<?php echo $base_path; ?>Menu.php"
                        class="nav-link <?php echo isActive('Menu.php', $current_page); ?>">Menu</a></li>
                <li class="nav-item"><a href="<?php echo $base_path; ?>about.php"
                        class="nav-link <?php echo isActive('about.php', $current_page); ?>">About</a></li>
                <li class="nav-item"><a href="<?php echo $base_path; ?>contact.php"
                        class="nav-link <?php echo isActive('contact.php', $current_page); ?>">Contact</a></li>
            </ul>

            <div class="nav-actions">
                <form class="search-bar" method="GET" action="<?php echo $base_path; ?>search.php">
                    <input type="text" name="q" placeholder="Search food..." value="<?php echo isset($_GET['q']) ? htmlspecialchars($_GET['q']) : ''; ?>">
                    <button type="submit"><i class="fas fa-search"></i></button>
                </form>

                <div class="cart-container" onclick="viewCart()">
                    <div class="cart-icon">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <div class="cart-count" id="cartCount"><?php echo $cartCount; ?></div>
                </div>

                <div class="user-actions">
                    <?php if ($_SESSION['currentUser']): ?>
                        <div class="profile-dropdown">
                            <button class="profile-btn" id="profileBtn">
                                <i class="fas fa-user-circle"></i>
                                <span><?php echo htmlspecialchars($_SESSION['currentUser']['fullname']); ?></span>
                                <i class="fas fa-chevron-down"></i>
                            </button>
                            <div class="dropdown-content" id="dropdownContent">
                                <a href="<?php echo $base_path; ?>profile.php" class="dropdown-item">
                                    <i class="fas fa-user"></i>
                                    My Profile
                                </a>
                                <a href="<?php echo $base_path; ?>messages.php" class="dropdown-item dropdown-message">
                                    <i class="fas fa-envelope"></i>
                                    <span>Messages</span>
                                </a>
                                <div class="dropdown-divider"></div>
                                <a href="#" class="dropdown-item logout-item" onclick="logout(); return false;">
                                    <i class="fas fa-sign-out-alt"></i>
                                    Logout
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <button class="btn btn-login" id="loginBtn" onclick="openModal('loginModal')">Login</button>
                        <button class="btn btn-signup" id="signupBtn" onclick="openModal('signupModal')">Register</button>
                    <?php endif; ?>
                </div>

                <div class="hamburger" id="hamburger">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
            </div>
        </nav>
    </div>
</header>

<form id="logoutForm" method="POST" action="<?php echo $base_path; ?>logout.php" style="display: none;">
    <input type="hidden" name="action" value="logout">
</form>

<script>
    function viewCart() {
        window.location.href = '<?php echo $base_path; ?>addtocart.php';
    }

    function logout() {
        const logoutForm = document.getElementById('logoutForm');
        if (!logoutForm) {
            console.error('Logout form not found.');
            return;
        }

        const submitLogout = () => {
            logoutForm.submit();
        };

        if (typeof firebase !== 'undefined' && firebase.auth) {
            firebase.auth().signOut()
                .then(submitLogout)
                .catch((error) => {
                    console.error('Firebase sign-out error:', error);
                    submitLogout();
                });
        } else {
            submitLogout();
        }
    }

    function openModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.style.display = 'flex';
        }
    }

    function setupProfileDropdown() {
        const profileBtn = document.getElementById('profileBtn');
        const dropdownContent = document.getElementById('dropdownContent');
        const hamburger = document.getElementById('hamburger');
        const navMenu = document.getElementById('navMenu');

        if (profileBtn && dropdownContent) {
            profileBtn.addEventListener('click', () => {
                dropdownContent.classList.toggle('active');
            });

            document.addEventListener('click', (e) => {
                if (!profileBtn.contains(e.target) && !dropdownContent.contains(e.target)) {
                    dropdownContent.classList.remove('active');
                }
            });
        }

        if (hamburger && navMenu) {
            hamburger.addEventListener('click', () => {
                navMenu.classList.toggle('active');
                hamburger.classList.toggle('active');
            });

            document.addEventListener('click', (e) => {
                if (!hamburger.contains(e.target) && !navMenu.contains(e.target)) {
                    navMenu.classList.remove('active');
                    hamburger.classList.remove('active');
                }
            });
        }
    }

    document.addEventListener('DOMContentLoaded', setupProfileDropdown);
</script>