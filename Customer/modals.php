<?php
// modals.php - Shared Login and Register Modals for all Customer pages
// Include this file before closing </body> tag in all Customer pages
?>

<!-- Signup Modal -->
<div class="modal signup-modal" id="signupModal">
    <div class="modal-content">
        <button class="close-modal" onclick="closeModal('signupModal')">&times;</button>

        <div class="signup-left">
            <h2 class="create-title">Create Account</h2>
            <p class="create-subtitle">Join our food community today!</p>
            <div class="create-attribute">Attribute: Elfgen. Caelen - Taste the Flames of the Philippines</div>
        </div>

        <div class="signup-right">
            <div class="form-header">
                <h2>Register</h2>
                <p>You Don't Have An Account, Create Register</p>
            </div>

            <div class="user-type-selector">
                <div class="user-type-btn" onclick="selectUserType(this, 'customer')">
                    <i class="fas fa-user"></i>
                    <h3>Customer</h3>
                    <p>Order food from restaurants</p>
                </div>
                <div class="user-type-btn" onclick="selectUserType(this, 'rider')">
                    <i class="fas fa-motorcycle"></i>
                    <h3>Delivery Rider</h3>
                    <p>Deliver food to customers</p>
                </div>
            </div>

            <form method="POST" id="signupForm" class="signup-form" action="Menu.php">
                <input type="hidden" name="action" value="signup">
                <input type="hidden" name="userType" id="userType" value="">

                <div class="form-group">
                    <label for="fullname">Full Name</label>
                    <div class="input-with-icon">
                        <i class="fas fa-user"></i>
                        <input type="text" id="fullname" name="fullname" class="form-control"
                            placeholder="Enter your full name" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <div class="input-with-icon">
                        <i class="fas fa-envelope"></i>
                        <input type="email" id="email" name="email" class="form-control"
                            placeholder="Enter your email" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="phone">Phone Number</label>
                    <div class="input-with-icon">
                        <i class="fas fa-phone"></i>
                        <input type="tel" id="phone" name="phone" class="form-control"
                            placeholder="Enter your phone number" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-with-icon">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="password" name="password" class="form-control"
                            placeholder="Enter your password" required>
                        <button type="button" class="password-toggle" onclick="togglePassword('password')">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="form-group" id="vehicleField" style="display: none;">
                    <label for="vehicle">Vehicle Type</label>
                    <div class="input-with-icon">
                        <i class="fas fa-car"></i>
                        <input type="text" id="vehicle" name="vehicle" class="form-control"
                            placeholder="e.g., Motorcycle, Bicycle, Car">
                    </div>
                </div>

                <div class="terms-checkbox">
                    <input type="checkbox" id="terms" name="terms" required>
                    <label for="terms">I agree to the <a href="#">Terms of Service</a> and <a href="#">Privacy
                            Policy</a></label>
                </div>

                <button type="submit" class="signup-btn">Create Account</button>

                <div class="signup-divider">
                    <span>or</span>
                </div>

                <button type="button" class="signup-google-btn" onclick="signInWithGoogle()">
                    <i class="fab fa-google"></i> Sign Up with Google
                </button>
            </form>

            <div class="signup-switch">
                Already have an account? <a onclick="switchToLogin()">Login here</a>
            </div>
        </div>
    </div>
</div>

<!-- Login Modal -->
<div class="modal login-modal" id="loginModal">
    <div class="modal-content">
        <button class="close-modal" onclick="closeModal('loginModal')">&times;</button>

        <div class="login-left">
            <h2 class="welcome-title">Welcome to FOOD-2-GO!</h2>
            <p class="welcome-subtitle">Taste the Flavors of the Philippines</p>
            <div class="welcome-attribute">Attribute: Elfgen. Caelen - Taste the Flames of the Philippines</div>
        </div>

        <div class="login-right">
            <div class="form-header">
                <h2>Login</h2>
                <p>You Are Already A Member, Exely Log in</p>
            </div>

            <!-- Display login error in modal -->
            <?php if (isset($_SESSION['login_error']) && $_SESSION['login_error']): ?>
                <div class="login-error" id="modalLoginError">
                    <?php echo $_SESSION['login_error']; ?>
                </div>
            <?php endif; ?>

            <form method="POST" id="loginForm" class="login-form" action="Menu.php">
                <input type="hidden" name="action" value="login">

                <div class="form-group">
                    <label for="loginEmail">Email</label>
                    <div class="input-with-icon">
                        <i class="fas fa-envelope"></i>
                        <input type="email" id="loginEmail" name="email" class="form-control"
                            placeholder="Enter your email" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="loginPassword">Password</label>
                    <div class="input-with-icon">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="loginPassword" name="password" class="form-control"
                            placeholder="Enter your password" required>
                        <button type="button" class="password-toggle" onclick="togglePassword('loginPassword')">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="login-btn">Login</button>

                <div class="login-divider">
                    <span>or</span>
                </div>

                <button type="button" class="google-btn" onclick="signInWithGoogle()">
                    <i class="fab fa-google"></i> Login with Google
                </button>
            </form>

            <div class="login-switch">
                You Don't Have An Account, <a onclick="switchToSignup()">Create Register</a>
            </div>
        </div>
    </div>
</div>

<script>
    // Application state
    let selectedUserType = '';

    // Firebase Google Sign-In
    function signInWithGoogle() {
        const provider = new firebase.auth.GoogleAuthProvider();
        
        firebase.auth().signInWithPopup(provider)
            .then((result) => {
                const user = result.user;
                const email = user.email;
                const fullname = user.displayName || email.split('@')[0];
                sendFirebaseUserToServer(email, fullname);
            })
            .catch((error) => {
                console.error('Google sign-in error:', error);
                alert('Google sign-in failed: ' + error.message);
            });
    }

    function sendFirebaseUserToServer(email, fullname) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.style.display = 'none';

        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'firebase_login';
        form.appendChild(actionInput);

        const emailInput = document.createElement('input');
        emailInput.type = 'hidden';
        emailInput.name = 'email';
        emailInput.value = email;
        form.appendChild(emailInput);

        const fullnameInput = document.createElement('input');
        fullnameInput.type = 'hidden';
        fullnameInput.name = 'fullname';
        fullnameInput.value = fullname;
        form.appendChild(fullnameInput);

        document.body.appendChild(form);
        form.submit();
    }

    // Modal functions
    function openModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.style.display = 'flex';
        }
    }

    function closeModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.style.display = 'none';
        }
    }

    function switchToLogin() {
        closeModal('signupModal');
        openModal('loginModal');
    }

    function switchToSignup() {
        closeModal('loginModal');
        openModal('signupModal');
    }

    // User type selection
    function selectUserType(element, type) {
        document.querySelectorAll('.user-type-btn').forEach(btn => {
            btn.classList.remove('selected');
        });

        element.classList.add('selected');
        selectedUserType = type;
        document.getElementById('userType').value = type;

        if (type === 'rider') {
            document.getElementById('vehicleField').style.display = 'block';
        } else {
            document.getElementById('vehicleField').style.display = 'none';
        }
    }

    // Password toggle functionality
    function togglePassword(fieldId) {
        const passwordField = document.getElementById(fieldId);
        const toggleBtn = passwordField.nextElementSibling;
        
        if (toggleBtn && toggleBtn.classList.contains('password-toggle')) {
            const toggleIcon = toggleBtn.querySelector('i');

            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordField.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }
    }

    // Close modal when clicking outside
    window.addEventListener('click', function (event) {
        if (event.target.classList.contains('modal')) {
            event.target.style.display = 'none';
        }
    });
</script>
