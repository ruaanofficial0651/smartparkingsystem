document.addEventListener('DOMContentLoaded', () => {
    // 1. Core slot update applicator used by both WebSocket events and polling fallback
    window.applySlotStateUpdate = (eventData) => {
        if (!eventData || !eventData.slot_id) return;

        const locationId = eventData.location_id;
        const slotId = eventData.slot_id;
        const nextState = eventData.state;

        // Update available space counters on facility card
        if (locationId) {
            const locationCard = document.querySelector(`[data-location-id="${locationId}"]`);
            if (locationCard) {
                const count = locationCard.querySelector('[data-available-count]');
                if (count && eventData.available_count !== undefined) {
                    count.textContent = eventData.available_count;
                }
            }
        }

        // Update all slot tiles matching this slotId (both customer search & admin dashboard)
        const tiles = document.querySelectorAll(`[data-slot-id="${slotId}"]`);
        tiles.forEach((tile) => {
            const previousState = tile.dataset.slotState;
            if (previousState === nextState) return;

            tile.dataset.slotState = nextState;
            tile.classList.remove('is-available', 'is-reserved', 'is-occupied', 'is-maintenance', 'is-blocked');
            tile.classList.add(`is-${nextState}`);

            const mark = tile.querySelector('.slot-mark');
            const action = tile.querySelector('.slot-action');
            const stateLabel = tile.querySelector('.slot-state-label');
            const adminDot = tile.querySelector('.admin-slot-dot');
            const adminLabel = tile.querySelector('.admin-slot small');

            if (mark) mark.textContent = ({ available: 'P', reserved: '•', occupied: '×', maintenance: '—', blocked: '⊘' })[nextState] ?? 'P';

            if (action instanceof HTMLButtonElement) {
                action.disabled = nextState !== 'available';
            } else if (action instanceof HTMLAnchorElement) {
                action.hidden = nextState !== 'available';
            }

            if (stateLabel) {
                stateLabel.hidden = nextState === 'available';
                stateLabel.textContent = nextState === 'available' ? '' : nextState.charAt(0).toUpperCase() + nextState.slice(1);
            }

            if (adminDot) adminDot.className = `admin-slot-dot ${nextState}`;
            if (adminLabel) adminLabel.textContent = ({ available: 'Available', reserved: 'Reserved', occupied: 'On site', maintenance: 'Closed', blocked: 'Blocked' })[nextState] ?? nextState;
        });
    };

    // 2. Real-time WebSocket connection (Laravel Reverb / Echo / native WebSocket)
    const initWebSocket = () => {
        if (window.Echo) {
            window.Echo.channel('parking.all')
                .listen('.slot.updated', (e) => {
                    window.applySlotStateUpdate(e);
                });
        } else if (window.SmartParkConfig?.reverbKey && window.WebSocket) {
            try {
                const cfg = window.SmartParkConfig;
                const scheme = cfg.reverbScheme === 'https' ? 'wss' : 'ws';
                const wsUrl = `${scheme}://${cfg.reverbHost}:${cfg.reverbPort}/app/${cfg.reverbKey}?protocol=7&client=js&version=8.4.0&flash=false`;
                const socket = new WebSocket(wsUrl);

                socket.onopen = () => {
                    socket.send(JSON.stringify({
                        event: 'pusher:subscribe',
                        data: { channel: 'parking.all' }
                    }));
                };

                socket.onmessage = (msg) => {
                    try {
                        const payload = JSON.parse(msg.data);
                        if (payload.event === 'slot.updated' || payload.event === '.slot.updated') {
                            const data = typeof payload.data === 'string' ? JSON.parse(payload.data) : payload.data;
                            window.applySlotStateUpdate(data);
                        }
                    } catch (err) {}
                };
            } catch (err) {
                // Graceful fallback to periodic polling
            }
        }
    };

    initWebSocket();

    // 3. Graceful Background Polling Fallback (ensures reliability when WebSocket daemon is offline)
    const liveContainers = document.querySelectorAll('[data-live-availability]');
    liveContainers.forEach((container) => {
        let availabilityRequestInFlight = false;

        const refreshAvailability = async () => {
            if (availabilityRequestInFlight) return;

            availabilityRequestInFlight = true;

            try {
                const response = await fetch(container.dataset.availabilityUrl, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });

                if (!response.ok) return;

                const payload = await response.json();

                payload.locations.forEach((location) => {
                    const card = container.querySelector(`[data-location-id="${location.id}"]`);
                    if (card) {
                        const count = card.querySelector('[data-available-count]');
                        if (count) count.textContent = location.available;
                    }

                    location.slots.forEach((slot) => {
                        window.applySlotStateUpdate({
                            location_id: location.id,
                            slot_id: slot.id,
                            state: slot.state
                        });
                    });
                });
            } catch (error) {
                // Retry automatically on next interval
            } finally {
                availabilityRequestInFlight = false;
            }
        };

        refreshAvailability();
        window.setInterval(refreshAvailability, 2000);
        window.addEventListener('pageshow', refreshAvailability);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                refreshAvailability();
            }
        });
    });

    // 4. Vehicle Picker sync
    document.querySelectorAll('[data-vehicle-picker]').forEach((picker) => {
        picker.addEventListener('change', () => {
            const locationId = picker.dataset.vehiclePicker;
            document.querySelectorAll(`[data-location-id="${locationId}"] [data-slot-vehicle]`).forEach((input) => {
                input.value = picker.value;
            });
        });
    });

    // 5. Hold Countdown Timer
    const countdown = document.querySelector('[data-countdown]');
    if (countdown?.dataset.countdown) {
        const output = countdown.querySelector('strong');
        const expiry = new Date(countdown.dataset.countdown).getTime();
        const updateCountdown = () => {
            const remaining = Math.max(0, Math.floor((expiry - Date.now()) / 1000));
            if (output) output.textContent = `${String(Math.floor(remaining / 60)).padStart(2, '0')}:${String(remaining % 60).padStart(2, '0')}`;
            if (remaining === 0) window.location.reload();
        };
        updateCountdown();
        window.setInterval(updateCountdown, 1000);
    }

    // 6. Facility map
    const mapElement = document.querySelector('#parking-location-map');
    if (mapElement) {
        const facilityCards = [...document.querySelectorAll('.parking-card[data-map-lat][data-map-lng]')]
            .map((card) => ({
                card,
                id: card.dataset.locationId,
                name: card.dataset.mapName,
                address: card.dataset.mapAddress,
                rate: card.dataset.mapRate,
                latitude: Number(card.dataset.mapLat),
                longitude: Number(card.dataset.mapLng),
            }))
            .filter((facility) => Number.isFinite(facility.latitude)
                && Number.isFinite(facility.longitude)
                && Math.abs(facility.latitude) <= 90
                && Math.abs(facility.longitude) <= 180);

        if (!window.L || facilityCards.length === 0) {
            mapElement.innerHTML = '<p class="parking-map-message">The map could not be loaded. You can still browse all facilities below.</p>';
        } else {
            const map = window.L.map(mapElement, { scrollWheelZoom: false });
            window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            }).addTo(map);

            const bounds = [];

            facilityCards.forEach((facility) => {
                const coordinates = [facility.latitude, facility.longitude];
                const availableCount = facility.card.querySelector('[data-available-count]');
                const marker = window.L.marker(coordinates, {
                    icon: window.L.divIcon({
                        className: 'parking-map-icon-wrap',
                        html: `<span class="parking-map-marker"><span>₹${facility.rate}</span><small>/hr</small></span>`,
                        iconSize: [76, 42],
                        iconAnchor: [38, 42],
                    }),
                    title: facility.name,
                    alt: `${facility.name}, ₹${facility.rate} per hour`,
                }).addTo(map);

                const popup = document.createElement('div');
                popup.className = 'parking-map-popup';
                const title = document.createElement('strong');
                title.textContent = facility.name;
                const address = document.createElement('p');
                address.textContent = facility.address;
                const spaces = document.createElement('p');
                spaces.className = 'parking-map-popup-spaces';
                spaces.textContent = `${availableCount?.textContent ?? '—'} spaces available · ₹${facility.rate}/hr`;
                const viewButton = document.createElement('button');
                viewButton.type = 'button';
                viewButton.textContent = 'View spaces';
                viewButton.addEventListener('click', () => {
                    facility.card.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    facility.card.classList.add('parking-card-highlight');
                    window.setTimeout(() => facility.card.classList.remove('parking-card-highlight'), 1800);
                });
                popup.append(title, address, spaces, viewButton);
                marker.bindPopup(popup);
                marker.on('popupopen', () => {
                    spaces.textContent = `${availableCount?.textContent ?? '—'} spaces available · ₹${facility.rate}/hr`;
                });
                bounds.push(coordinates);

                facility.card.addEventListener('mouseenter', () => marker.openPopup());
            });

            map.fitBounds(bounds, { padding: [42, 42], maxZoom: 12 });

            const locateButton = document.querySelector('[data-map-locate]');
            locateButton?.addEventListener('click', () => {
                if (!navigator.geolocation) {
                    locateButton.querySelector('span').textContent = 'Location unavailable';
                    return;
                }

                locateButton.disabled = true;
                locateButton.querySelector('span').textContent = 'Finding you…';
                navigator.geolocation.getCurrentPosition((position) => {
                    const userCoordinates = [position.coords.latitude, position.coords.longitude];
                    window.L.circleMarker(userCoordinates, {
                        radius: 8,
                        color: '#fff',
                        weight: 3,
                        fillColor: '#3976ba',
                        fillOpacity: 1,
                    }).addTo(map).bindPopup('You are here').openPopup();
                    map.flyTo(userCoordinates, 13);
                    locateButton.disabled = false;
                    locateButton.querySelector('span').textContent = 'Use my location';
                }, () => {
                    locateButton.disabled = false;
                    locateButton.querySelector('span').textContent = 'Location unavailable';
                    window.setTimeout(() => {
                        locateButton.querySelector('span').textContent = 'Use my location';
                    }, 2500);
                }, { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 });
            });

            window.setTimeout(() => map.invalidateSize(), 0);
        }
    }
});
