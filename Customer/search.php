<?php
// search.php - Search functionality for food items
include 'conn.php';
session_start();

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Initialize user if not exists
if (!isset($_SESSION['currentUser'])) {
    $_SESSION['currentUser'] = null;
}

// Get search query
$searchQuery = isset($_GET['q']) ? trim($_GET['q']) : '';
$searchResults = [];
$hasResults = false;

// Perform search if query is provided
if (!empty($searchQuery)) {
    $searchTerm = $conn->real_escape_string($searchQuery);
    
    // Search in name, description, and category
    $sql = "SELECT * FROM menu_items 
            WHERE status = 'active' 
            AND (name LIKE '%$searchTerm%' 
                 OR description LIKE '%$searchTerm%' 
                 OR category LIKE '%$searchTerm%')
            ORDER BY 
                CASE 
                    WHEN name LIKE '$searchTerm%' THEN 1
                    WHEN name LIKE '%$searchTerm%' THEN 2
                    WHEN description LIKE '%$searchTerm%' THEN 3
                    ELSE 4
                END,
                name ASC";
    
    $result = $conn->query($sql);
    
    if ($result && $result->num_rows > 0) {
        $hasResults = true;
        while ($row = $result->fetch_assoc()) {
            $searchResults[] = $row;
        }
    }
}

// Get current cart count
$cartCount = 0;
if (isset($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cartCount += $item['quantity'];
    }
}

// Determine if we're in Customer directory or root
$in_customer_dir = (strpos($_SERVER['PHP_SELF'], '/Customer/') !== false);
$base_path = $in_customer_dir ? '' : 'Customer/';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Search Results - FOOD-2-GO</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="menu.css">
    <style>
        .search-container {
            padding: 40px 20px;
            min-height: 60vh;
        }
        
        .search-header {
            text-align: center;
            margin-bottom: 40px;
        }
        
        .search-header h1 {
            font-size: 2.5em;
            color: var(--primary, #FF6B35);
            margin-bottom: 10px;
        }
        
        .search-header .search-query {
            font-size: 1.2em;
            color: var(--gray, #6c757d);
            font-weight: 500;
        }
        
        .search-results-count {
            text-align: center;
            margin-bottom: 30px;
            color: var(--gray, #6c757d);
            font-size: 1.1em;
        }
        
        .no-results {
            text-align: center;
            padding: 60px 20px;
        }
        
        .no-results i {
            font-size: 4em;
            color: var(--gray, #6c757d);
            margin-bottom: 20px;
        }
        
        .no-results h2 {
            color: var(--gray, #6c757d);
            margin-bottom: 10px;
        }
        
        .no-results p {
            color: var(--gray, #6c757d);
            font-size: 1.1em;
        }
        
        .search-suggestions {
            margin-top: 30px;
            text-align: center;
        }
        
        .search-suggestions h3 {
            color: var(--gray, #6c757d);
            margin-bottom: 15px;
        }
        
        .suggestion-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            justify-content: center;
        }
        
        .suggestion-tag {
            background: var(--light-gray, #E9ECEF);
            padding: 8px 16px;
            border-radius: 20px;
            color: var(--dark, #2c3e50);
            text-decoration: none;
            transition: all 0.3s ease;
        }
        
        .suggestion-tag:hover {
            background: var(--primary, #FF6B35);
            color: white;
        }
        
        .stock-info {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 0.85em;
            margin: 5px 0;
        }
        
        .stock-high {
            color: #06d6a0;
        }
        
        .stock-medium {
            color: #ffd166;
        }
        
        .stock-low {
            color: #ef476f;
        }
        
        .stock-out {
            color: #6c757d;
        }
        
        .out-of-stock-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1.2em;
            z-index: 2;
            border-radius: 12px;
        }
        
        .buy-btn:disabled {
            background: #6c757d !important;
            cursor: not-allowed;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <?php include '../navbar.php'; ?>
    
    <div class="container">
        <div class="search-container">
            <div class="search-header">
                <h1><i class="fas fa-search"></i> Search Results</h1>
                <?php if (!empty($searchQuery)): ?>
                    <div class="search-query">Searching for: "<strong><?php echo htmlspecialchars($searchQuery); ?></strong>"</div>
                <?php endif; ?>
            </div>
            
            <?php if (empty($searchQuery)): ?>
                <div class="no-results">
                    <i class="fas fa-search"></i>
                    <h2>Enter a search term</h2>
                    <p>Please enter a food name, description, or category to search.</p>
                </div>
            <?php elseif ($hasResults): ?>
                <div class="search-results-count">
                    Found <?php echo count($searchResults); ?> result<?php echo count($searchResults) !== 1 ? 's' : ''; ?>
                </div>
                
                <div class="menu-container">
                    <?php
                    foreach ($searchResults as $row) {
                        $itemId = $row['id'];
                        $itemName = htmlspecialchars($row['name']);
                        $itemPrice = $row['price'];
                        $itemImage = $row['image_url'] ?: 'PictureProd/default.jpg';
                        $itemCategory = htmlspecialchars($row['category']);
                        $isBestseller = $row['is_bestseller'];
                        $isPopular = $row['is_popular'];
                        $isSpicy = $row['is_spicy'];
                        $rating = isset($row['rating']) ? (float)$row['rating'] : 0.0;
                        $stocks = $row['stocks'] ?? 0;
                        $itemsSold = $row['items_sold'] ?? 0;
                        
                        // Determine stock status
                        $stock_class = '';
                        $stock_text = '';
                        if ($stocks > 20) {
                            $stock_class = 'stock-high';
                            $stock_text = "$stocks in stock";
                        } elseif ($stocks > 10) {
                            $stock_class = 'stock-medium';
                            $stock_text = "$stocks in stock";
                        } elseif ($stocks > 0) {
                            $stock_class = 'stock-low';
                            $stock_text = "Only $stocks left";
                        } else {
                            $stock_class = 'stock-out';
                            $stock_text = "Out of stock";
                        }
                        
                        // Determine badge
                        $badge = '';
                        if ($isBestseller) $badge = 'Bestseller';
                        elseif ($isPopular) $badge = 'Popular';
                        elseif ($isSpicy) $badge = 'Spicy';
                        
                        // Format price
                        $formattedPrice = number_format($itemPrice, 2);
                        
                        // Check if item is out of stock
                        $isOutOfStock = $stocks <= 0;
                    ?>
                    <div class="menu-item" 
                        data-id="<?php echo $itemId; ?>" 
                        data-name="<?php echo $itemName; ?>" 
                        data-price="<?php echo $itemPrice; ?>" 
                        data-image="<?php echo $itemImage; ?>" 
                        data-category="<?php echo $itemCategory; ?>"
                        data-stocks="<?php echo $stocks; ?>">
                        <?php if ($isOutOfStock): ?>
                        <div class="out-of-stock-overlay">
                            <div>Out of Stock</div>
                        </div>
                        <?php endif; ?>
                        <div class="item-overlay" onclick="viewProduct(this.parentElement)"></div>
                        <div class="image-wrapper">
                            <img src="<?php echo $itemImage; ?>" alt="<?php echo $itemName; ?>" onerror="this.src='PictureProd/default.jpg'">
                            <?php if ($badge): ?>
                            <div class="badge"><?php echo $badge; ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="menu-content">
                            <h3><?php echo $itemName; ?></h3>
                            <div class="rating">
                                <?php
                                $fullStars = floor($rating);
                                $hasHalfStar = ($rating - $fullStars) >= 0.5;
                                
                                for ($i = 0; $i < $fullStars; $i++) {
                                    echo '<i class="fas fa-star"></i>';
                                }
                                if ($hasHalfStar) {
                                    echo '<i class="fas fa-star-half-alt"></i>';
                                    $fullStars++;
                                }
                                for ($i = $fullStars; $i < 5; $i++) {
                                    echo '<i class="far fa-star"></i>';
                                }
                                echo ' <span style="color: var(--gray); font-size: 0.9em;">(' . number_format($rating, 1) . ')</span>';
                                ?>
                            </div>
                            <div class="stock-info <?php echo $stock_class; ?>">
                                <i class="fas fa-box"></i>
                                <span><?php echo $stock_text; ?></span>
                            </div>
                            <?php if ($itemsSold > 0): ?>
                            <div class="items-sold-info" style="font-size: 0.85em; color: #28a745; margin: 5px 0;">
                                <i class="fas fa-shopping-bag"></i>
                                <span><?php echo number_format($itemsSold); ?> sold</span>
                            </div>
                            <?php endif; ?>
                            <span class="price">₱<?php echo $formattedPrice; ?></span>
                            <button class="buy-btn" 
                                    onclick="handleBuyClick(<?php echo $itemId; ?>, '<?php echo addslashes($itemName); ?>', <?php echo $itemPrice; ?>, <?php echo $stocks; ?>, '<?php echo $itemImage; ?>', event)"
                                    <?php echo $isOutOfStock ? 'disabled' : ''; ?>>
                                <i class="fas fa-shopping-cart"></i> 
                                <?php echo $isOutOfStock ? 'Out of Stock' : 'Buy Now'; ?>
                            </button>
                        </div>
                    </div>
                    <?php
                    }
                    ?>
                </div>
            <?php else: ?>
                <div class="no-results">
                    <i class="fas fa-search-minus"></i>
                    <h2>No results found</h2>
                    <p>We couldn't find any items matching "<strong><?php echo htmlspecialchars($searchQuery); ?></strong>"</p>
                    
                    <div class="search-suggestions">
                        <h3>Try searching for:</h3>
                        <div class="suggestion-tags">
                            <?php
                            // Get popular categories
                            $categories_sql = "SELECT DISTINCT category FROM menu_items WHERE status = 'active' LIMIT 5";
                            $categories_result = $conn->query($categories_sql);
                            if ($categories_result && $categories_result->num_rows > 0) {
                                while ($cat_row = $categories_result->fetch_assoc()) {
                                    echo '<a href="search.php?q=' . urlencode($cat_row['category']) . '" class="suggestion-tag">' . htmlspecialchars($cat_row['category']) . '</a>';
                                }
                            }
                            ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <footer>
        <div class="container">
            <div class="footer-content">
                <div class="footer-section">
                    <h3>FOOD-2-GO</h3>
                    <p>Authentic Filipino cuisine delivered right to your doorstep. Taste the flavors of the Philippines with our carefully crafted dishes.</p>
                </div>
                <div class="footer-section">
                    <h3>Quick Links</h3>
                    <ul class="footer-links">
                        <li><a href="Menu.php">Menu</a></li>
                        <li><a href="about.php">About Us</a></li>
                        <li><a href="contact.php">Contact</a></li>
                        <li><a href="offers.php">Offers</a></li>
                    </ul>
                </div>
            </div>
            <div class="footer-bottom">
                <p>© 2023 FOOD-2-GO - All rights reserved</p>
            </div>
        </div>
    </footer>
    
    <script>
        // Handle buy button click
        function handleBuyClick(itemId, itemName, price, stocks, itemImage, event) {
            event.stopPropagation();
            
            if (stocks <= 0) {
                alert('Sorry, this item is out of stock!');
                return;
            }
            
            <?php if (!$_SESSION['currentUser']): ?>
                alert('Please log in to add items to your cart.');
                window.location.href = 'Menu.php?login_required=1';
                return;
            <?php endif; ?>
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'Menu.php';
            form.style.display = 'none';
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            actionInput.value = 'add_to_cart';
            form.appendChild(actionInput);
            
            const itemIdInput = document.createElement('input');
            itemIdInput.type = 'hidden';
            itemIdInput.name = 'itemId';
            itemIdInput.value = itemId;
            form.appendChild(itemIdInput);
            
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
            
            const itemImageInput = document.createElement('input');
            itemImageInput.type = 'hidden';
            itemImageInput.name = 'itemImage';
            itemImageInput.value = itemImage || '';
            form.appendChild(itemImageInput);
            
            document.body.appendChild(form);
            form.submit();
        }
        
        // View product functionality
        function viewProduct(element) {
            const productId = element.getAttribute('data-id');
            const productName = element.getAttribute('data-name');
            window.location.href = 'PreviewMenu.php?item=' + encodeURIComponent(productName) + '&id=' + productId;
        }
    </script>
</body>
</html>
<?php
$conn->close();
?>

