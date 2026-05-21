<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Map Sample</title>
    <script src='https://api.mapbox.com/mapbox-gl-js/v2.15.0/mapbox-gl.js'></script>
    <link href='https://api.mapbox.com/mapbox-gl-js/v2.15.0/mapbox-gl.css' rel='stylesheet' />
    <style>
        body { margin: 0; padding: 20px; font-family: Arial, sans-serif; }
        #map { height: 400px; width: 100%; border: 2px solid #ccc; border-radius: 8px; }
        #location-info { margin-top: 20px; padding: 10px; background-color: #f9f9f9; border-radius: 4px; text-align: center; }
    </style>
</head>
<body>
    <div id="map"></div>
    <div id="location-info">Click on the map to add a pin and see location details</div>
    <script>
        mapboxgl.accessToken = 'MAPBOX_API_KEY';
        // https://console.mapbox.com/account/access-tokens/
        const map = new mapboxgl.Map({
            container: 'map',
            style: 'mapbox://styles/mapbox/streets-v11',
            center: [120.5919, 18.1989], // tapno nakatutok dagos laoag
            zoom: 12
        });

        let currentMarker = null;

        map.on('click', (e) => {
            const lngLat = e.lngLat;
            if (currentMarker) {
                currentMarker.remove();
            }
            
            fetch(`https://api.mapbox.com/geocoding/v5/mapbox.places/${lngLat.lng},${lngLat.lat}.json?access_token=${mapboxgl.accessToken}`)
            .then(response => response.json())
            .then(data => {
                const place = data.features[0]?.place_name || 'Unknown location';
                currentMarker = new mapboxgl.Marker()
                    .setLngLat(lngLat)
                    .setPopup(new mapboxgl.Popup().setHTML(`Location: ${place}<br>Lat: ${lngLat.lat.toFixed(6)}<br>Lng: ${lngLat.lng.toFixed(6)}`))
                    .addTo(map);
                document.getElementById('location-info').innerHTML = `Current Pin Location: ${place}<br>Latitude: ${lngLat.lat.toFixed(6)}<br>Longitude: ${lngLat.lng.toFixed(6)}`;
            });
        });
    </script>
</body>
</html>