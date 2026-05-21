// Handle buy button click
function handleBuyClick(itemName, price, event) {
    event.stopPropagation();

    <?php if (!$_SESSION['currentUser']): ?>
        pendingCartItem = { itemName, price };
        
        const notification = document.getElementById('loginNotification');
        notification.textContent = `Please log in to add ${itemName} to your cart.`;
        notification.style.display = 'block';

        setTimeout(() => {
            notification.style.display = 'none';
        }, 3000);

        openModal('loginModal');
        return;
    <?php else: ?>
        // User is logged in - show session info
        const notification = document.getElementById('loginNotification');
        notification.style.display = 'block';

        setTimeout(() => {
            notification.style.display = 'none';
        }, 5000);
    <?php endif; ?>

    <?php if (!$_SESSION['selectedAddress']): ?>
        alert('Please select a delivery address before adding items to your cart.');
        openModal('addressModal');
        return;
    <?php endif; ?>

    // Submit form to add to cart
    const form = document.createElement('form');
    form.method = 'POST';
    form.style.display = 'none';
    
    const actionInput = document.createElement('input');
    actionInput.type = 'hidden';
    actionInput.name = 'action';
    actionInput.value = 'add_to_cart';
    form.appendChild(actionInput);
    
    const itemNameInput = document.createElement('input');
    itemNameInput.type = 'hidden';
    itemNameInput.name = 'itemName';
    itemNameInput.value = itemName;
    form.appendChild(itemNameInput);
    
    const itemPriceInput = document.createElement('input');
    itemPriceInput.type = 'hidden';
    itemPriceInput.name = 'itemPrice';
    itemPriceInput.value = price;
    form.appendChild(itemPriceInput);
    
    document.body.appendChild(form);
    form.submit();
}