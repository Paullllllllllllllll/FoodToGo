// View product functionality - REDIRECT TO PREVIEW PAGE
function viewProduct(element) {
    const productName = element.getAttribute('data-name');
    
    // Convert product name to URL-friendly format
    const productId = productName.toLowerCase().replace(/\s+/g, '-');
    
    // Redirect to preview page
    window.location.href = `previewmenu.php?product=${productId}`;
}