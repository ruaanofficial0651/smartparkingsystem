@extends('layouts.app')

@section('title', 'QR Gate Scanner & Pass Verification')

@section('content')
<section class="page-shell narrow-shell">
    <div class="page-intro">
        <div>
            <div class="eyebrow">SMARTPARK GATE ACCESS</div>
            <h1>QR Pass Verification<span class="heading-period">.</span></h1>
            <p>
                Station: <strong>{{ $assignedLocation?->name ?? 'All Facilities (Super Admin)' }}</strong>
                @if($assignedLocation)
                    · <small>{{ $assignedLocation->city }}</small>
                @endif
            </p>
        </div>
        <span class="intro-icon">⌖</span>
    </div>

    <!-- Scanner Input Panel -->
    <div class="panel" style="margin-bottom: 1.5rem;">
        <div class="panel-heading">
            <span class="eyebrow">SCAN OR ENTER REFERENCE</span>
            <h2>Gate Entry &amp; Exit Scanner</h2>
            <p>Scan driver QR parking pass or enter booking reference directly.</p>
        </div>

        <!-- Camera Viewport (Optional) -->
        <div id="cameraBox" style="display:none; margin-bottom:1rem; text-align:center; background:#0f172a; padding:12px; border-radius:10px;">
            <video id="scannerVideo" style="width:100%; max-width:400px; height:auto; border-radius:8px; background:#000;" playsinline></video>
            <div style="margin-top:8px;">
                <button type="button" class="button button-quiet" id="stopCameraBtn" style="color:#fff;">Stop Camera</button>
            </div>
        </div>

        <form id="verifyForm" class="form-stack" onsubmit="event.preventDefault(); window.verifyCode();">
            <div style="display:flex; gap:0.5rem; align-items:center;">
                <input type="text" id="codeInput" class="form-field" placeholder="e.g. PKG-20261004-ABCDEF or scan QR" style="flex:1; height:42px; font-weight:600; text-transform:uppercase;" required autofocus autocomplete="off">
                <button class="button button-primary" type="submit" id="verifyBtn" style="white-space:nowrap; height:42px;">Verify Pass <span>↗</span></button>
                <button type="button" class="button button-outline" id="startCameraBtn" style="height:42px;" title="Scan with camera">📷</button>
            </div>
        </form>
    </div>

    <!-- Verification Result Card (Dynamic) -->
    <div id="resultCard" style="display:none; margin-bottom:2rem;">
        <article class="pass-card" style="border:2px solid #cbd5e1;" id="passContainer">
            <div class="pass-top">
                <div>
                    <span class="eyebrow" id="resultEyebrow">PASS VERIFICATION</span>
                    <h2 id="resultLocationName">—</h2>
                    <p id="resultLocationAddress">—</p>
                </div>
                <span class="pass-status status-pill" id="resultStatusPill">Verified</span>
            </div>

            <div class="pass-divider"><span></span><span></span></div>

            <!-- Verification Status Banner -->
            <div id="statusBanner" style="padding:1rem; border-radius:8px; margin:0.75rem 0; font-weight:600; font-size:0.9rem;">
                <span id="bannerText">Checking pass...</span>
            </div>

            <!-- 5 Standard Spec Checks -->
            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:1rem; margin:1rem 0;">
                <div style="font-size:0.75rem; font-weight:700; color:#475569; letter-spacing:0.04em; margin-bottom:0.5rem;">GATE ACCESS AUDIT CHECKLIST</div>
                <ul style="list-style:none; padding:0; margin:0; display:grid; grid-template-columns:1fr 1fr; gap:0.5rem; font-size:0.85rem;" id="checksList">
                    <li id="checkBooking">● Booking Exists in Database</li>
                    <li id="checkSignature">● QR Pass Integrity Valid</li>
                    <li id="checkFacility">● Correct Facility / Station Match</li>
                    <li id="checkVehicle">● Vehicle Registration Matches</li>
                    <li id="checkTiming">● Timing &amp; Arrival Window Valid</li>
                    <li id="checkSlot">● Space Physically Available</li>
                </ul>
            </div>

            <div class="pass-details">
                <div>
                    <span>DRIVER</span>
                    <strong id="resultDriverName">—</strong>
                    <small id="resultDriverEmail">—</small>
                </div>
                <div>
                    <span>VEHICLE</span>
                    <strong id="resultVehicleRegistration">—</strong>
                    <small id="resultVehicleDetails">—</small>
                </div>
                <div>
                    <span>SPACE CODE</span>
                    <strong id="resultSlotCode">—</strong>
                    <small id="resultSlotLocation">—</small>
                </div>
                <div>
                    <span>RESERVATION TIME</span>
                    <strong id="resultStartsAt">—</strong>
                    <small id="resultEndsAt">—</small>
                </div>
                <div>
                    <span>ENTRY TIME</span>
                    <strong id="resultEntryAt">Not checked in</strong>
                </div>
                <div>
                    <span>DEPARTURE / OVERSTAY</span>
                    <strong id="resultExitAt">—</strong>
                    <small id="resultOverstay">—</small>
                </div>
                <div>
                    <span>BOOKING REFERENCE</span>
                    <strong class="reference-value" id="resultReference">—</strong>
                </div>
                <div>
                    <span>PAYMENT STATUS</span>
                    <strong class="pass-amount" id="resultAmount">—</strong>
                    <small id="resultPaymentStatus">—</small>
                </div>
            </div>

            <!-- Gate Action Button Container -->
            <div style="padding:1.25rem 0 0.5rem 0; border-top:1px solid #e2e8f0; text-align:center;" id="actionContainer">
                <button type="button" class="button button-primary button-wide" id="checkInBtn" style="display:none; font-size:1rem; height:46px;">
                    ✓ Allow Entry &amp; Check In Vehicle
                </button>
                <button type="button" class="button button-dark button-wide" id="checkOutBtn" style="display:none; font-size:1rem; height:46px;">
                    ↗ Complete Check Out &amp; Open Exit Gate
                </button>
            </div>
        </article>
    </div>

    <!-- Navigation / Help -->
    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:1rem;">
        <a class="button button-outline" href="{{ route('admin.dashboard') }}">← Back to Operations</a>
        <span style="font-size:0.8rem; color:#64748b;">SmartPark Gate Access Control</span>
    </div>
</section>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    let currentBooking = null;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

    window.verifyCode = async (codeToVerify) => {
        const input = document.getElementById('codeInput');
        const code = codeToVerify || input.value.trim();
        if (!code) return;

        const verifyBtn = document.getElementById('verifyBtn');
        verifyBtn.disabled = true;
        verifyBtn.textContent = 'Verifying...';

        try {
            const response = await fetch('{{ route('admin.scanner.verify') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ code: code })
            });

            const data = await response.json();
            renderVerification(data);
        } catch (e) {
            alert('Verification request failed. Please check network connection.');
        } finally {
            verifyBtn.disabled = false;
            verifyBtn.textContent = 'Verify Pass ↗';
        }
    };

    function renderVerification(data) {
        const card = document.getElementById('resultCard');
        card.style.display = 'block';

        if (!data.booking) {
            // Not found error
            document.getElementById('statusBanner').style.background = '#fef2f2';
            document.getElementById('statusBanner').style.color = '#991b1b';
            document.getElementById('bannerText').textContent = '❌ ' + (data.message || 'Pass not found.');
            document.getElementById('checkBooking').textContent = '❌ Booking Not Found in Database';
            document.getElementById('checkInBtn').style.display = 'none';
            document.getElementById('checkOutBtn').style.display = 'none';
            return;
        }

        currentBooking = data.booking;

        // Details
        document.getElementById('resultLocationName').textContent = data.booking.location_name;
        document.getElementById('resultLocationAddress').textContent = data.booking.location_address;
        document.getElementById('resultDriverName').textContent = data.booking.driver_name;
        document.getElementById('resultDriverEmail').textContent = data.booking.driver_email;
        document.getElementById('resultVehicleRegistration').textContent = data.booking.vehicle_registration;
        document.getElementById('resultVehicleDetails').textContent = data.booking.vehicle_model + (data.booking.is_ev ? ' · ⚡ EV' : '');
        document.getElementById('resultSlotCode').textContent = data.booking.slot_code;
        document.getElementById('resultSlotLocation').textContent = data.booking.slot_floor + ' · ' + data.booking.slot_zone;
        document.getElementById('resultStartsAt').textContent = data.booking.starts_at;
        document.getElementById('resultEndsAt').textContent = 'Until ' + data.booking.ends_at;
        document.getElementById('resultEntryAt').textContent = data.booking.entry_at || 'Not checked in';
        document.getElementById('resultExitAt').textContent = data.booking.exit_at || '—';
        document.getElementById('resultOverstay').textContent = data.booking.status === 'completed'
            ? data.booking.overstay_minutes + ' min · ₹' + Number(data.booking.overstay_amount).toFixed(2)
            : '—';
        document.getElementById('resultReference').textContent = data.booking.reference;
        document.getElementById('resultAmount').textContent = '₹' + data.booking.total_amount;
        document.getElementById('resultPaymentStatus').textContent = 'Status: ' + data.booking.payment_status.toUpperCase();

        const pill = document.getElementById('resultStatusPill');
        pill.textContent = data.booking.status.toUpperCase();
        pill.className = 'pass-status status-pill status-' + (data.booking.status === 'checked_in' ? 'green' : (data.booking.status === 'confirmed' ? 'blue' : 'muted'));

        // Checklist items
        const c = data.checks;
        updateCheck('checkBooking', c.booking_exists, 'Booking Exists in Database');
        updateCheck('checkSignature', c.signature_valid, 'QR Pass Integrity Valid');
        updateCheck('checkFacility', c.facility_match, 'Facility Station Matches Terminal');
        updateCheck('checkVehicle', c.vehicle_valid, 'Vehicle Details Matched');
        updateCheck('checkTiming', c.timing_valid, 'Arrival Window Valid');
        updateCheck('checkSlot', c.slot_available, 'Slot Space Available');

        // Banner
        const banner = document.getElementById('statusBanner');
        if (data.booking.status === 'completed') {
            banner.style.background = '#ecfdf5';
            banner.style.color = '#065f46';
            const overstayMessage = data.booking.overstay_minutes > 0
                ? ' Overstay: ' + data.booking.overstay_minutes + ' min · Extra charge: ₹' + Number(data.booking.overstay_amount).toFixed(2) + '.'
                : ' Session completed without overstay.';
            banner.textContent = '✓ Vehicle checked out at ' + data.booking.exit_at + '.' + overstayMessage;
        } else if (data.valid) {
            banner.style.background = '#ecfdf5';
            banner.style.color = '#065f46';
            banner.textContent = '✓ ' + data.message;
        } else {
            banner.style.background = '#fef2f2';
            banner.style.color = '#991b1b';
            banner.textContent = '⚠ ' + data.message;
        }

        // Actions
        const checkInBtn = document.getElementById('checkInBtn');
        const checkOutBtn = document.getElementById('checkOutBtn');

        checkInBtn.style.display = data.actions.can_check_in ? 'inline-block' : 'none';
        checkOutBtn.style.display = data.actions.can_check_out ? 'inline-block' : 'none';
    }

    function updateCheck(elementId, passed, label) {
        const el = document.getElementById(elementId);
        if (!el) return;
        el.textContent = (passed ? '✓ ' : '❌ ') + label;
        el.style.color = passed ? '#047857' : '#b91c1c';
        el.style.fontWeight = passed ? '500' : '700';
    }

    async function executeAction(action) {
        if (!currentBooking) return;
        const btn = action === 'check_in' ? document.getElementById('checkInBtn') : document.getElementById('checkOutBtn');
        btn.disabled = true;
        btn.textContent = 'Processing...';

        try {
            const response = await fetch('{{ route('admin.scanner.process') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    booking_id: currentBooking.id,
                    action: action
                })
            });

            const result = await response.json();
            if (result.success) {
                alert(result.message);
                // Re-verify to update status on card
                window.verifyCode(currentBooking.reference);
            } else {
                alert(result.message || 'Action failed');
            }
        } catch (e) {
            alert('Network error while processing gate action.');
        } finally {
            btn.disabled = false;
            btn.textContent = action === 'check_in'
                ? '✓ Allow Entry & Check In Vehicle'
                : '↗ Complete Check Out & Open Exit Gate';
        }
    }

    document.getElementById('checkInBtn').addEventListener('click', () => executeAction('check_in'));
    document.getElementById('checkOutBtn').addEventListener('click', () => executeAction('check_out'));

    // Camera Support (BarcodeDetector / MediaDevices if browser supports it)
    const startCameraBtn = document.getElementById('startCameraBtn');
    const stopCameraBtn = document.getElementById('stopCameraBtn');
    const cameraBox = document.getElementById('cameraBox');
    const video = document.getElementById('scannerVideo');
    let videoStream = null;
    let detectorInterval = null;

    startCameraBtn.addEventListener('click', async () => {
        if (!navigator.mediaDevices?.getUserMedia) {
            alert('Camera scanner is not supported on this browser. Please type or paste the booking reference.');
            return;
        }

        try {
            videoStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            video.srcObject = videoStream;
            await video.play();
            cameraBox.style.display = 'block';

            if ('BarcodeDetector' in window) {
                const detector = new BarcodeDetector({ formats: ['qr_code'] });
                detectorInterval = setInterval(async () => {
                    try {
                        const barcodes = await detector.detect(video);
                        if (barcodes.length > 0) {
                            const raw = barcodes[0].rawValue;
                            stopCamera();
                            document.getElementById('codeInput').value = raw;
                            window.verifyCode(raw);
                        }
                    } catch (err) {}
                }, 400);
            }
        } catch (err) {
            alert('Could not access camera. Please enter reference manually.');
        }
    });

    function stopCamera() {
        if (detectorInterval) clearInterval(detectorInterval);
        if (videoStream) {
            videoStream.getTracks().forEach(t => t.stop());
            videoStream = null;
        }
        cameraBox.style.display = 'none';
    }

    stopCameraBtn.addEventListener('click', stopCamera);
});
</script>
@endpush
@endsection
