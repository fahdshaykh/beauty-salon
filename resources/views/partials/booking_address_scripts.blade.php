<!-- GOOGLE PLACES ADDRESS AUTOCOMPLETE & CURRENT LOCATION -->
<style>
    .pac-container {
        z-index: 99999 !important;
    }
    .places-new-suggestions-dropdown {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background: #ffffff;
        border: 1px solid #ced4da;
        border-top: none;
        border-radius: 0 0 8px 8px;
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.14);
        list-style: none;
        margin: 0;
        padding: 0;
        max-height: 250px;
        overflow-y: auto;
        z-index: 99999;
        display: none;
    }
    .places-new-suggestion-item {
        padding: 10px 14px;
        cursor: pointer;
        font-size: 13px;
        color: #333;
        border-bottom: 1px solid #f1f1f1;
        display: flex;
        align-items: center;
    }
    .places-new-suggestion-item:last-child {
        border-bottom: none;
    }
    .places-new-suggestion-item:hover {
        background-color: #f8f9fa;
        color: #007bff;
    }
    .places-new-suggestion-item i {
        color: #dc3545;
        margin-right: 8px;
        font-size: 12px;
    }
</style>

@if(config('services.google.maps_api_key'))
<script src="https://maps.googleapis.com/maps/api/js?key={{ config('services.google.maps_api_key') }}&libraries=places&v=weekly&callback=initGooglePlacesAutocomplete" async defer></script>
<script>
var modernPlacesInitialized = false;
var placesSessionToken = null;
var placesDebounceTimer = null;

function escapeAddressHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

async function initModernPlacesAutocomplete(input) {
    if (modernPlacesInitialized) return true;
    try {
        if (!google.maps.importLibrary) return false;
        var placesLib = await google.maps.importLibrary("places");
        if (!placesLib || !placesLib.AutocompleteSuggestion) return false;

        modernPlacesInitialized = true;
        placesSessionToken = new placesLib.AutocompleteSessionToken();

        var container = input.closest('.input-group') || input.parentElement;
        if (container) {
            container.style.position = 'relative';
        }

        var dropdown = document.getElementById('places_new_suggestions_list');
        if (!dropdown) {
            dropdown = document.createElement('ul');
            dropdown.id = 'places_new_suggestions_list';
            dropdown.className = 'places-new-suggestions-dropdown';
            (container || input.parentElement).appendChild(dropdown);
        }

        function closeDropdown() {
            dropdown.style.display = 'none';
            dropdown.innerHTML = '';
        }

        input.addEventListener('input', function(e) {
            var query = e.target.value.trim();
            if (query.length < 2) {
                closeDropdown();
                return;
            }

            clearTimeout(placesDebounceTimer);
            placesDebounceTimer = setTimeout(async function() {
                try {
                    var request = {
                        input: query,
                        sessionToken: placesSessionToken
                    };
                    var response = await placesLib.AutocompleteSuggestion.fetchAutocompleteSuggestions(request);
                    var suggestions = (response && response.suggestions) ? response.suggestions : [];

                    if (!suggestions || suggestions.length === 0) {
                        closeDropdown();
                        return;
                    }

                    dropdown.innerHTML = '';
                    suggestions.forEach(function(sug) {
                        var text = (sug.placePrediction && sug.placePrediction.text && sug.placePrediction.text.text)
                            ? sug.placePrediction.text.text
                            : '';
                        if (!text) return;

                        var li = document.createElement('li');
                        li.className = 'places-new-suggestion-item';
                        li.innerHTML = '<i class="fas fa-map-marker-alt"></i><span>' + escapeAddressHtml(text) + '</span>';
                        li.addEventListener('mousedown', async function(evt) {
                            evt.preventDefault();
                            input.value = text;
                            closeDropdown();

                            try {
                                if (sug.placePrediction && typeof sug.placePrediction.toPlace === 'function') {
                                    var place = sug.placePrediction.toPlace();
                                    await place.fetchFields({ fields: ['formattedAddress'] });
                                    if (place && place.formattedAddress) {
                                        input.value = place.formattedAddress;
                                    }
                                }
                            } catch (placeErr) {
                                // Keep suggestion text if fetchFields is unavailable
                            }

                            placesSessionToken = new placesLib.AutocompleteSessionToken();
                        });
                        dropdown.appendChild(li);
                    });

                    if (dropdown.children.length > 0) {
                        dropdown.style.display = 'block';
                    } else {
                        closeDropdown();
                    }
                } catch (err) {
                    console.warn('Places API (New) fetch error:', err);
                    closeDropdown();
                }
            }, 250);
        });

        input.addEventListener('blur', function() {
            setTimeout(closeDropdown, 250);
        });

        document.addEventListener('click', function(e) {
            if (!dropdown.contains(e.target) && e.target !== input) {
                closeDropdown();
            }
        });

        return true;
    } catch (e) {
        console.warn('Could not initialize Places API (New):', e);
        return false;
    }
}

async function initGooglePlacesAutocomplete() {
    var input = document.getElementById('booking_address');
    if (!input || typeof google === 'undefined' || !google.maps) {
        return;
    }

    // 1. Try modern Places API (New) AutocompleteSuggestion first
    var modernSuccess = await initModernPlacesAutocomplete(input);
    if (modernSuccess) {
        return;
    }

    // 2. Fallback to legacy google.maps.places.Autocomplete if available
    if (google.maps.places && google.maps.places.Autocomplete) {
        try {
            var autocomplete = new google.maps.places.Autocomplete(input, {
                types: ['geocode', 'establishment']
            });

            autocomplete.addListener('place_changed', function() {
                var place = autocomplete.getPlace();
                if (place && place.formatted_address) {
                    input.value = place.formatted_address;
                }
            });

            input.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    var pacContainer = document.querySelector('.pac-container');
                    if (pacContainer && pacContainer.style.display !== 'none') {
                        e.preventDefault();
                    }
                }
            });
        } catch (e) {
            console.warn('Legacy Autocomplete error:', e);
        }
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof google !== 'undefined' && google.maps) {
            initGooglePlacesAutocomplete();
        }
    });
} else {
    if (typeof google !== 'undefined' && google.maps) {
        initGooglePlacesAutocomplete();
    }
}
</script>
@else
<!-- Fallback to Photon API if no Google Maps API Key is configured -->
<script>
(function() {
    let photonDebounce = null;
    const photonDatalistId = 'photon-places-list';

    if ($('#' + photonDatalistId).length === 0) {
        $('<datalist id="' + photonDatalistId + '"></datalist>').appendTo('body');
    }

    $(document).on('keyup', '#booking_address', function() {
        const query = $(this).val().trim();
        const $input = $(this);

        if (query.length < 3) return;

        clearTimeout(photonDebounce);

        photonDebounce = setTimeout(function() {
            const apiUrl = 'https://photon.komoot.io/api/?q=' + encodeURIComponent(query) + '&limit=8&lang=en';

            $.getJSON(apiUrl)
            .done(function(data) {
                if (!data.features || data.features.length === 0) return;

                const $datalist = $('#' + photonDatalistId);
                $datalist.empty();

                data.features.forEach(function(feature) {
                    const props = feature.properties;
                    const addressParts = [];

                    if (props.name) addressParts.push(props.name);
                    if (props.street) addressParts.push(props.street);
                    if (props.housenumber) addressParts.push(props.housenumber);
                    if (props.postcode) addressParts.push(props.postcode);
                    if (props.city) addressParts.push(props.city);
                    if (props.state) addressParts.push(props.state);
                    if (props.country) addressParts.push(props.country);

                    const displayText = addressParts.filter(Boolean).join(', ');

                    $datalist.append(
                        $('<option></option>')
                            .val(displayText)
                            .attr('data-lat', feature.geometry.coordinates[1])
                            .attr('data-lon', feature.geometry.coordinates[0])
                    );
                });

                $input.attr('list', photonDatalistId);
            })
            .fail(function(xhr, status, error) {
                console.log('Autocomplete error:', xhr.responseText || error);
            });
        }, 300);
    });
})();
</script>
@endif

<script>
(function() {
    function setAddressStatus(type, message) {
        var el = document.getElementById('address_location_status');
        if (!el) return;

        el.className = 'form-text mt-1 small';
        if (type === 'success') {
            el.classList.add('text-success');
            el.innerHTML = '<i class="fas fa-check-circle mr-1"></i>' + message;
        } else if (type === 'error') {
            el.classList.add('text-danger');
            el.innerHTML = '<i class="fas fa-exclamation-circle mr-1"></i>' + message;
        } else {
            el.classList.add('text-muted');
            el.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i>' + message;
        }
        el.style.display = 'block';
    }

    async function reverseWithGoogleGeocoder(lat, lng) {
        if (typeof google === 'undefined' || !google.maps) return null;

        try {
            var GeocoderClass = google.maps.Geocoder;
            if (!GeocoderClass && google.maps.importLibrary) {
                var geocodingLib = await google.maps.importLibrary('geocoding');
                GeocoderClass = geocodingLib && geocodingLib.Geocoder;
            }
            if (!GeocoderClass) return null;

            var geocoder = new GeocoderClass();
            var response = await new Promise(function(resolve, reject) {
                geocoder.geocode({ location: { lat: lat, lng: lng } }, function(results, status) {
                    if (status === 'OK' && results && results[0] && results[0].formatted_address) {
                        resolve(results[0].formatted_address);
                    } else {
                        reject(new Error('Geocoder status: ' + status));
                    }
                });
            });
            return response;
        } catch (err) {
            return null;
        }
    }

    async function reverseWithGooglePlacesNew(lat, lng) {
        if (typeof google === 'undefined' || !google.maps || !google.maps.importLibrary) return null;

        try {
            var placesLib = await google.maps.importLibrary('places');
            if (!placesLib || !placesLib.Place || typeof placesLib.Place.searchNearby !== 'function') {
                return null;
            }

            var res = await placesLib.Place.searchNearby({
                locationRestriction: {
                    center: { lat: lat, lng: lng },
                    radius: 80
                },
                maxResultCount: 1,
                fields: ['formattedAddress', 'displayName']
            });

            var first = res && res.places && res.places[0];
            if (!first) return null;
            return first.formattedAddress || first.displayName || null;
        } catch (err) {
            return null;
        }
    }

    async function reverseWithPhoton(lat, lng) {
        try {
            var url = 'https://photon.komoot.io/reverse?lat=' + encodeURIComponent(lat) + '&lon=' + encodeURIComponent(lng);
            var resp = await fetch(url);
            if (!resp.ok) return null;
            var data = await resp.json();
            var feat = data && data.features && data.features[0];
            if (!feat || !feat.properties) return null;

            var p = feat.properties;
            var parts = [];
            if (p.name && p.name !== p.street) parts.push(p.name);
            var streetLine = [p.housenumber, p.street].filter(Boolean).join(' ');
            if (streetLine) parts.push(streetLine);
            if (p.city || p.town || p.village) parts.push(p.city || p.town || p.village);
            if (p.state) parts.push(p.state);
            if (p.postcode) parts.push(p.postcode);
            if (p.country) parts.push(p.country);

            return parts.filter(Boolean).join(', ') || null;
        } catch (err) {
            return null;
        }
    }

    async function resolveCoordinatesToAddress(lat, lng) {
        // 1. Google Geocoder (when Geocoding API is enabled)
        var addr = await reverseWithGoogleGeocoder(lat, lng);
        if (addr) return addr;

        // 2. Google Places API (New) nearby lookup
        addr = await reverseWithGooglePlacesNew(lat, lng);
        if (addr) return addr;

        // 3. Open Photon reverse lookup fallback
        addr = await reverseWithPhoton(lat, lng);
        if (addr) return addr;

        return lat.toFixed(6) + ', ' + lng.toFixed(6);
    }

    function bindCurrentLocationButton() {
        var btn = document.getElementById('btnUseCurrentLocation');
        var input = document.getElementById('booking_address');
        if (!btn || !input || btn.dataset.boundLocation === '1') return;
        btn.dataset.boundLocation = '1';

        btn.addEventListener('click', function() {
            if (!navigator.geolocation) {
                setAddressStatus('error', 'Geolocation is not supported by your browser. Please type your address above.');
                return;
            }

            var originalHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin text-primary"></i><span class="ml-1 d-none d-sm-inline">Locating...</span>';
            setAddressStatus('loading', 'Detecting your current location...');

            navigator.geolocation.getCurrentPosition(
                async function(position) {
                    try {
                        var lat = position.coords.latitude;
                        var lng = position.coords.longitude;
                        var resolved = await resolveCoordinatesToAddress(lat, lng);

                        input.value = resolved;
                        input.dispatchEvent(new Event('change', { bubbles: true }));

                        var dropdown = document.getElementById('places_new_suggestions_list');
                        if (dropdown) {
                            dropdown.style.display = 'none';
                        }

                        setAddressStatus('success', 'Current location filled! Feel free to add your flat/house number if needed.');
                        input.focus();
                    } catch (e) {
                        setAddressStatus('error', 'Could not look up your street address. Please type it manually.');
                    } finally {
                        btn.disabled = false;
                        btn.innerHTML = originalHtml;
                    }
                },
                function(err) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;

                    if (err && err.code === 1) {
                        setAddressStatus('error', 'Location access was denied. Please allow location permission or type your address manually.');
                    } else if (err && err.code === 3) {
                        setAddressStatus('error', 'Location request timed out. Please try again or type your address manually.');
                    } else {
                        setAddressStatus('error', 'Unable to detect your location. Please type your address manually.');
                    }
                },
                {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 60000
                }
            );
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindCurrentLocationButton);
    } else {
        bindCurrentLocationButton();
    }
})();
</script>
