// Add to cart functionality
function addToCart(itemName, price, event) {
  // Stop event propagation to prevent triggering the viewProduct function
  if (event) {
    event.stopPropagation();
  }
  
  // Generate a unique ID for the cart item
  const id = new Date().getTime();
  
  // Get the image source
  const image = event.target.closest('.menu-item').getAttribute('data-image');
  
  // Add item to cart
  const existingItem = cartItems.find(item => item.name === itemName);
  
  if (existingItem) {
    existingItem.quantity += 1;
  } else {
    cartItems.push({
      id: id,
      name: itemName,
      price: price,
      image: image,
      quantity: 1
    });
  }
  
  // Save to localStorage
  localStorage.setItem('cartItems', JSON.stringify(cartItems));
  
  cartCount = cartItems.reduce((total, item) => total + item.quantity, 0);
  document.getElementById('cartCount').textContent = cartCount;
  
  // Show notification
  const notification = document.getElementById('cartNotification');
  notification.textContent = `${itemName} added to cart!`;
  notification.style.display = 'block';
  
  // Hide notification after 3 seconds
  setTimeout(() => {
    notification.style.display = 'none';
  }, 3000);
  
  console.log(`Added to cart: ${itemName} - ₱${price}`);
}