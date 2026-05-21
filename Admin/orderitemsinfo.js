function showOrderDetails(orderId) {
    // Create AJAX request to fetch order details
    const xhr = new XMLHttpRequest();
    xhr.open('GET', `get_order_details.php?order_id=${orderId}`, true);
    xhr.onload = function () {
        if (xhr.status === 200) {
            try {
                const order = JSON.parse(xhr.responseText);
                console.log('Order data:', order); // Debug log

                // Populate dialog with order data
                document.getElementById('dialogOrderId').textContent = `#${order.id || 'N/A'}`;
                document.getElementById('dialogCustomer').textContent = order.customer_name || 'Customer';
                document.getElementById('dialogAmount').textContent = `₱${parseFloat(order.total_amount || 0).toFixed(2)}`;
                document.getElementById('dialogDate').textContent = order.order_date ? 
                    new Date(order.order_date).toLocaleString('en-US', {
                        month: 'short',
                        day: 'numeric',
                        year: 'numeric',
                        hour: 'numeric',
                        minute: 'numeric',
                        hour12: true
                    }) : 'N/A';
                document.getElementById('dialogAddress').textContent = order.delivery_address || 'Not specified';
                document.getElementById('dialogPayment').textContent = order.payment_method || 'Not specified';
                document.getElementById('dialogNotes').textContent = order.customer_notes || 'No notes';

                // Set status with appropriate styling
                const statusElement = document.getElementById('dialogStatus');
                const status = order.status || 'unknown';
                statusElement.textContent = status.charAt(0).toUpperCase() + status.slice(1);
                statusElement.className = `order-status status-${status.toLowerCase()}`;

                // Populate order items with enhanced quantity display
                const itemsContainer = document.getElementById('dialogItems');
                if (order.items && Array.isArray(order.items) && order.items.length > 0) {
                    itemsContainer.innerHTML = order.items.map(item => {
                        const itemName = item.name || item.menu_item_name || 'Unknown Item';
                        const itemPrice = parseFloat(item.unit_price || item.menu_price || item.price || 0);
                        const itemQuantity = parseInt(item.quantity || 1);
                        const itemTotal = itemPrice * itemQuantity;
                        const itemDescription = item.description || '';
                        const itemCategory = item.category || '';
                        const itemImage = item.image_url || item.image || '';

                        return `
                            <div class="order-item">
                                <div class="item-header">
                                    <strong>${itemName}</strong>
                                    <span class="item-price">₱${itemTotal.toFixed(2)}</span>
                                </div>
                                <div class="item-details">
                                    <div class="quantity-info">
                                        <span class="item-quantity">Quantity: <strong>${itemQuantity}</strong></span>
                                        <span class="item-unit-price">(₱${itemPrice.toFixed(2)} each)</span>
                                    </div>
                                    ${itemDescription ? `<div class="item-description">${itemDescription}</div>` : ''}
                                    ${itemCategory ? `<div class="item-category">Category: ${itemCategory}</div>` : ''}
                                </div>
                                ${itemImage ? `<div class="item-image"><img src="${itemImage}" alt="${itemName}" style="max-width: 100px; max-height: 80px; border-radius: 5px;"></div>` : ''}
                            </div>
                        `;
                    }).join('');

                    // Add total quantity summary
                    const totalQuantity = order.total_quantity || order.items.reduce((sum, item) => sum + parseInt(item.quantity || 1), 0);
                    itemsContainer.innerHTML += `
                        <div class="order-summary">
                            <div style="display: flex; justify-content: space-between; font-weight: bold;">
                                <span>Total Items:</span>
                                <span>${totalQuantity}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; font-weight: bold; margin-top: 5px;">
                                <span>Order Total:</span>
                                <span>₱${parseFloat(order.total_amount || 0).toFixed(2)}</span>
                            </div>
                        </div>
                    `;
                } else {
                    itemsContainer.innerHTML = '<div class="order-item">No items found for this order</div>';
                }

                // Show the dialog
                document.getElementById('orderDialog').style.display = 'flex';
            } catch (e) {
                console.error('Error parsing order data:', e);
                console.error('Response text:', xhr.responseText);
                alert('Error parsing order details. Please check the console for details.');
            }
        } else {
            console.error('Server error:', xhr.status, xhr.responseText);
            alert('Error fetching order details. Server returned: ' + xhr.status);
        }
    };
    xhr.onerror = function () {
        alert('Error fetching order details. Please try again.');
    };
    xhr.send();
}