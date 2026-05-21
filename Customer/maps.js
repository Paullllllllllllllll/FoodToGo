// Map functionality
let currentLat = 18.1978; // Default: Laoag City coordinates
let currentLng = 120.5960;
let mapIframe = null;

function initializeMap() {
    const mapContainer = document.getElementById('mapContainer');
    
    // Clear previous map
    mapContainer.innerHTML = '';
    
    // Create new map iframe with proper styling
    mapIframe = document.createElement('iframe');
    mapIframe.width = '100%';
    mapIframe.height = '100%';
    mapIframe.frameBorder = '0';
    mapIframe.scrolling = 'no';
    mapIframe.marginHeight = '0';
    mapIframe.marginWidth = '0';
    mapIframe.style.border = 'none';
    mapIframe.style.borderRadius = '8px';
    
    // Set initial map source to Laoag City
    updateMapSource(currentLat, currentLng);
    mapContainer.appendChild(mapIframe);
    
    // Update hidden fields with current coordinates
    document.getElementById('addressLat').value = currentLat;
    document.getElementById('addressLng').value = currentLng;
    
    // Auto-fill Laoag City details
    updateAddressFields({
        street: 'Laoag City Center',
        city: 'Laoag City',
        zipcode: '2900',
        country: 'Philippines'
    });
}

function updateMapSource(lat, lng) {
    if (mapIframe) {
        mapIframe.src = `https://maps.google.com/maps?q=${lat},${lng}&z=15&output=embed`;
    }
}

function useCurrentLocation() {
    if (!navigator.geolocation) {
        showMessage('Geolocation is not supported by this browser.', 'error');
        return;
    }

    // Show loading state
    const button = event.target;
    const originalText = button.innerHTML;
    button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Getting Location...';
    button.disabled = true;

    // Configure geolocation options
    const options = {
        enableHighAccuracy: true,
        timeout: 15000, // 15 seconds timeout
        maximumAge: 60000 // Cache for 1 minute
    };

    navigator.geolocation.getCurrentPosition(
        function(position) {
            currentLat = position.coords.latitude;
            currentLng = position.coords.longitude;
            
            // Update map
            updateMapSource(currentLat, currentLng);
            
            // Update hidden fields
            document.getElementById('addressLat').value = currentLat;
            document.getElementById('addressLng').value = currentLng;
            
            // Reverse geocode to get address details
            reverseGeocode(currentLat, currentLng);
            
            // Reset button
            button.innerHTML = originalText;
            button.disabled = false;
            
            // Show success message
            showMessage('Current location set successfully!', 'success');
        },
        function(error) {
            // Reset button
            button.innerHTML = originalText;
            button.disabled = false;
            
            let errorMessage = 'Unable to get current location. ';
            
            switch(error.code) {
                case error.PERMISSION_DENIED:
                    errorMessage = 'Location access denied. Please enable location permissions in your browser settings and try again.';
                    // Provide detailed instructions
                    showDetailedLocationInstructions();
                    break;
                case error.POSITION_UNAVAILABLE:
                    errorMessage = 'Location information is currently unavailable. Please check your device location settings.';
                    break;
                case error.TIMEOUT:
                    errorMessage = 'Location request timed out. Please check your internet connection and try again.';
                    break;
                default:
                    errorMessage = 'An unknown error occurred while getting your location.';
            }
            
            showMessage(errorMessage, 'error');
            console.error('Geolocation error:', error);
            
            // Fallback to Laoag City
            fallbackToLaoagCity();
        },
        options
    );
}

function showDetailedLocationInstructions() {
    // Create a more detailed help message
    const helpMessage = `
        <div style="text-align: left; padding: 10px;">
            <h4 style="margin-bottom: 10px; color: var(--dark);">How to enable location access:</h4>
            <ul style="text-align: left; margin-left: 20px;">
                <li><strong>Chrome:</strong> Click the lock icon in address bar → Site settings → Location → Allow</li>
                <li><strong>Firefox:</strong> Click the (i) icon in address bar → Permissions → Location → Allow</li>
                <li><strong>Safari:</strong> Safari → Preferences → Websites → Location → Allow for this website</li>
                <li><strong>Edge:</strong> Click the lock icon → Permissions → Location → Allow</li>
            </ul>
            <p style="margin-top: 10px; font-size: 0.9em; color: var(--gray);">
                Alternatively, you can search for your address manually using the search box.
            </p>
        </div>
    `;
    
    // Show in a modal or detailed alert
    const detailedModal = document.createElement('div');
    detailedModal.style.cssText = `
        position: fixed;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        background: white;
        padding: 20px;
        border-radius: 12px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        z-index: 4000;
        max-width: 500px;
        width: 90%;
        max-height: 80vh;
        overflow-y: auto;
    `;
    
    detailedModal.innerHTML = `
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; border-bottom: 2px solid var(--light); padding-bottom: 10px;">
            <h3 style="margin: 0; color: var(--dark);">Location Access Required</h3>
            <button onclick="this.parentElement.parentElement.remove()" style="background: none; border: none; font-size: 1.5em; cursor: pointer; color: var(--gray);">&times;</button>
        </div>
        ${helpMessage}
        <div style="margin-top: 20px; display: flex; gap: 10px; justify-content: flex-end;">
            <button onclick="this.parentElement.parentElement.remove(); manualLocationEntry()" class="btn-primary" style="padding: 8px 16px;">
                <i class="fas fa-map-marker-alt"></i> Enter Address Manually
            </button>
            <button onclick="this.parentElement.parentElement.remove()" class="btn-secondary" style="padding: 8px 16px;">
                Close
            </button>
        </div>
    `;
    
    document.body.appendChild(detailedModal);
    
    // Add overlay
    const overlay = document.createElement('div');
    overlay.style.cssText = `
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.5);
        z-index: 3999;
    `;
    overlay.onclick = function() {
        detailedModal.remove();
        overlay.remove();
    };
    document.body.appendChild(overlay);
}

function fallbackToLaoagCity() {
    // Set to Laoag City coordinates
    currentLat = 18.1978;
    currentLng = 120.5960;
    
    // Update map
    updateMapSource(currentLat, currentLng);
    
    // Update hidden fields
    document.getElementById('addressLat').value = currentLat;
    document.getElementById('addressLng').value = currentLng;
    
    // Auto-fill Laoag City details
    updateAddressFields({
        street: 'Laoag City Center',
        city: 'Laoag City',
        zipcode: '2900',
        country: 'Philippines'
    });
    
    showMessage('Using Laoag City as default location. You can search for your specific address.', 'info');
}

function manualLocationEntry() {
    // Focus on search input and show help text
    const searchInput = document.getElementById('searchLocationInput');
    searchInput.focus();
    searchInput.placeholder = 'Type your complete address here...';
    
    showMessage('Please enter your complete address in the search box above.', 'info');
}

function searchLocation() {
    const searchInput = document.getElementById('searchLocationInput');
    const address = searchInput.value.trim();
    
    if (!address) {
        showMessage('Please enter an address to search.', 'error');
        searchInput.focus();
        return;
    }

    // Show loading state
    const button = event.target;
    const originalText = button.innerHTML;
    button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Searching...';
    button.disabled = true;

    // Enhanced geocoding with better Laoag City support
    geocodeAddress(address)
        .then(location => {
            currentLat = location.lat;
            currentLng = location.lng;
            
            // Update map
            updateMapSource(currentLat, currentLng);
            
            // Update hidden fields
            document.getElementById('addressLat').value = currentLat;
            document.getElementById('addressLng').value = currentLng;
            
            // Auto-fill the address fields
            updateAddressFields(location.address);
            
            // Reset button
            button.innerHTML = originalText;
            button.disabled = false;
            
            showMessage('Address found and location set!', 'success');
        })
        .catch(error => {
            // Reset button
            button.innerHTML = originalText;
            button.disabled = false;
            
            showMessage('Unable to find the address. Please try a different search term or be more specific.', 'error');
            console.error('Geocoding error:', error);
        });
}

// Enhanced geocoding function with better Laoag City support
function geocodeAddress(address) {
    return new Promise((resolve, reject) => {
        // Simulate API call delay
        setTimeout(() => {
            const normalizedAddress = address.toLowerCase();
            
            // Enhanced sample locations with better Laoag City coverage
            const sampleLocations = {
                // Laoag City locations
                'laoag': { lat: 18.1978, lng: 120.5960, address: { street: 'Laoag City Center', city: 'Laoag City', zipcode: '2900', country: 'Philippines' } },
                'laoag city': { lat: 18.1978, lng: 120.5960, address: { street: 'Laoag City Center', city: 'Laoag City', zipcode: '2900', country: 'Philippines' } },
                'ilocos norte': { lat: 18.1667, lng: 120.5833, address: { street: 'Ilocos Norte Provincial Capitol', city: 'Laoag City', zipcode: '2900', country: 'Philippines' } },
                
                // Other major Philippine cities
                'manila': { lat: 14.5995, lng: 120.9842, address: { street: 'Intramuros', city: 'Manila', zipcode: '1002', country: 'Philippines' } },
                'quezon city': { lat: 14.6760, lng: 121.0437, address: { street: 'Quezon City Hall', city: 'Quezon City', zipcode: '1100', country: 'Philippines' } },
                'makati': { lat: 14.5547, lng: 121.0244, address: { street: 'Ayala Avenue', city: 'Makati', zipcode: '1200', country: 'Philippines' } },
                'cebu': { lat: 10.3157, lng: 123.8854, address: { street: 'Cebu City Hall', city: 'Cebu City', zipcode: '6000', country: 'Philippines' } },
                'davao': { lat: 7.1907, lng: 125.4553, address: { street: 'Davao City Hall', city: 'Davao City', zipcode: '8000', country: 'Philippines' } }
            };

            let foundLocation = null;

            // Check if the address contains any of our sample locations
            for (const [key, location] of Object.entries(sampleLocations)) {
                if (normalizedAddress.includes(key)) {
                    foundLocation = location;
                    break;
                }
            }

            if (foundLocation) {
                resolve(foundLocation);
            } else {
                // Default to Laoag City for unknown addresses in the region
                // or try to extract street name
                const streetName = address.split(',')[0].trim();
                resolve({
                    lat: 18.1978,
                    lng: 120.5960,
                    address: {
                        street: streetName || 'Unknown Street',
                        city: 'Laoag City',
                        zipcode: '2900',
                        country: 'Philippines'
                    }
                });
            }
        }, 800); // Simulate API delay
    });
}

function reverseGeocode(lat, lng) {
    // Simulated reverse geocoding with Laoag City context
    setTimeout(() => {
        // Check if coordinates are near Laoag City
        const isNearLaoag = Math.abs(lat - 18.1978) < 1 && Math.abs(lng - 120.5960) < 1;
        
        const address = {
            street: `Near ${isNearLaoag ? 'Laoag City' : 'Your Location'}`,
            city: isNearLaoag ? 'Laoag City' : 'Auto-detected Location',
            zipcode: isNearLaoag ? '2900' : '1000',
            country: 'Philippines'
        };
        updateAddressFields(address);
    }, 500);
}

function updateAddressFields(address) {
    if (address.street) document.getElementById('street').value = address.street;
    if (address.city) document.getElementById('city').value = address.city;
    if (address.zipcode) document.getElementById('zipcode').value = address.zipcode;
    if (address.country) document.getElementById('country').value = address.country;
}

function showMessage(message, type) {
    // Remove any existing messages first
    const existingMessages = document.querySelectorAll('.temp-message');
    existingMessages.forEach(msg => msg.remove());
    
    // Create a temporary message element
    const messageDiv = document.createElement('div');
    messageDiv.className = 'temp-message';
    messageDiv.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 15px 20px;
        border-radius: 8px;
        color: white;
        font-weight: 500;
        z-index: 3000;
        max-width: 400px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        transition: all 0.3s ease;
        opacity: 0;
        transform: translateX(100px);
    `;
    
    // Set background color based on type
    if (type === 'success') {
        messageDiv.style.background = 'var(--success)';
    } else if (type === 'error') {
        messageDiv.style.background = 'var(--danger)';
    } else if (type === 'info') {
        messageDiv.style.background = 'var(--primary)';
    } else {
        messageDiv.style.background = 'var(--gray)';
    }
    
    messageDiv.innerHTML = `
        <div style="display: flex; align-items: center; gap: 10px;">
            <i class="fas ${
                type === 'success' ? 'fa-check-circle' : 
                type === 'error' ? 'fa-exclamation-circle' : 
                type === 'info' ? 'fa-info-circle' : 'fa-bell'
            }"></i>
            <span>${message}</span>
        </div>
    `;
    
    document.body.appendChild(messageDiv);
    
    // Animate in
    setTimeout(() => {
        messageDiv.style.opacity = '1';
        messageDiv.style.transform = 'translateX(0)';
    }, 10);
    
    // Remove message after appropriate time
    const duration = type === 'error' ? 5000 : 3000;
    setTimeout(() => {
        messageDiv.style.opacity = '0';
        messageDiv.style.transform = 'translateX(100px)';
        setTimeout(() => {
            if (messageDiv.parentNode) {
                messageDiv.parentNode.removeChild(messageDiv);
            }
        }, 300);
    }, duration);
}

// Enhanced modal functions
function openAddAddressModal() {
    document.getElementById('addAddressModal').classList.add('active');
    // Initialize map when modal opens
    setTimeout(() => {
        initializeMap();
        // Focus on search input
        document.getElementById('searchLocationInput').focus();
    }, 100);
}

function closeAddAddressModal() {
    document.getElementById('addAddressModal').classList.remove('active');
    // Reset form but keep Laoag City as default
    document.getElementById('addressForm').reset();
    // Reset to Laoag City coordinates
    currentLat = 18.1978;
    currentLng = 120.5960;
}

// Update the rest of your existing functions to use the new geolocation handling