// View cart function - Redirect to Addtocart.php
function viewCart() {
    window.location.href = 'Addtocart.php';
}

// View product functionality - Updated to link to PreviewMenu.php
function viewProduct(element) {
    const productName = element.getAttribute('data-name');
    window.location.href = 'PreviewMenu.php?item=' + encodeURIComponent(productName);
}

// Filter menu by category
function filterMenu(category) {
    const menuItems = document.querySelectorAll('.menu-item');
    const tabs = document.querySelectorAll('.tab');

    tabs.forEach(tab => {
        if (tab.textContent === category) {
            tab.classList.add('active');
        } else {
            tab.classList.remove('active');
        }
    });

    menuItems.forEach(item => {
        if (category === 'All' || item.getAttribute('data-category') === category) {
            item.style.display = 'flex';
        } else {
            item.style.display = 'none';
        }
    });
}

// Modal functionality
function openModal(modalId) {
    document.getElementById(modalId).style.display = 'flex';
    
    // Show Laoag City map when opening address modal
    if (modalId === 'addressModal') {
        showMap(18.1978, 120.5960);
    }
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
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
                                function viewCart() {
                                    window.location.href = 'Addtocart.php';
                                }
                            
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

// Logout function
function logout() {
    // Submit form to logout
    const form = document.createElement('form');
    form.method = 'POST';
    form.style.display = 'none';
    
    const actionInput = document.createElement('input');
    actionInput.type = 'hidden';
    actionInput.name = 'action';
    actionInput.value = 'logout';
    form.appendChild(actionInput);
    
    document.body.appendChild(form);
    form.submit();
}

// Close modal when clicking outside
window.addEventListener('click', function (event) {
    if (event.target.classList.contains('modal')) {
        event.target.style.display = 'none';
    }
});