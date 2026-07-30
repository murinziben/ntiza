<?php
require_once '../includes/bootstrap.php';
require_role(ROLE_FARMER);

$user       = get_logged_in_user();
$pdo        = get_db_connection();
$booking_id = (int)($_GET['id'] ?? 0);

if (!$booking_id) {
    set_flash_message('error', 'Invalid booking.');
    redirect(SITE_URL . '/farmer/my_bookings.php');
}

$stmt = $pdo->prepare("
    SELECT b.*,
           e.name       AS equipment_name,
           e.type       AS equipment_type,
           e.photo      AS equipment_photo,
           eo.full_name AS owner_name,
           eo.phone     AS owner_phone,
           ex.full_name AS expert_name,
           ex.phone     AS expert_phone,
           ep.specialization,
           a.full_name  AS agent_name,
           a.phone      AS agent_phone
    FROM bookings b
    LEFT JOIN equipment e       ON e.id  = b.equipment_id
    LEFT JOIN users eo          ON eo.id = e.owner_id
    LEFT JOIN users ex          ON ex.id = b.expert_id
    LEFT JOIN expert_profiles ep ON ep.user_id = b.expert_id
    LEFT JOIN users a           ON a.id  = b.agent_id
    WHERE b.id = ? AND b.farmer_id = ?
");
$stmt->execute([$booking_id, $user['id']]);
$booking = $stmt->fetch();

if (!$booking) {
    set_flash_message('error', 'Booking not found.');
    redirect(SITE_URL . '/farmer/my_bookings.php');
}

// Status history
$stmt = $pdo->prepare("
    SELECT bsl.*, u.full_name AS changed_by_name
    FROM booking_status_log bsl
    LEFT JOIN users u ON u.id = bsl.changed_by
    WHERE bsl.booking_id = ?
    ORDER BY bsl.changed_at ASC
");
$stmt->execute([$booking_id]);
$status_log = $stmt->fetchAll();

// Check if already reviewed
$stmt = $pdo->prepare('SELECT id FROM reviews WHERE booking_id = ? AND farmer_id = ?');
$stmt->execute([$booking_id, $user['id']]);
$existing_review = $stmt->fetch();

// Handle cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('error', 'Invalid request.');
        redirect(SITE_URL . '/farmer/booking_detail.php?id=' . $booking_id);
    }

    if ($_POST['action'] === 'cancel' && $booking['status'] === 'pending') {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ? AND farmer_id = ?");
            $stmt->execute([$booking_id, $user['id']]);
            log_booking_status($booking_id, $booking['status'], 'cancelled', $user['id'], 'Cancelled by farmer');
            create_notification($user['id'], 'Booking Cancelled', 'Your booking ' . $booking['booking_ref'] . ' has been cancelled.', 'booking');
            $pdo->commit();
            set_flash_message('success', 'Booking cancelled successfully.');
            redirect(SITE_URL . '/farmer/my_bookings.php');
        } catch (Exception $e) {
            $pdo->rollBack();
            set_flash_message('error', 'Cancellation failed. Please try again.');
            redirect(SITE_URL . '/farmer/booking_detail.php?id=' . $booking_id);
        }
    }

    // Submit review
    if ($_POST['action'] === 'review' && $booking['status'] === 'completed' && !$existing_review) {
        $rating  = (int)($_POST['rating']  ?? 0);
        $comment = sanitize_input($_POST['comment'] ?? '');
        if ($rating >= 1 && $rating <= 5) {
            $stmt = $pdo->prepare('INSERT INTO reviews (booking_id, farmer_id, rating, comment) VALUES (?, ?, ?, ?)');
            $stmt->execute([$booking_id, $user['id'], $rating, $comment]);
            set_flash_message('success', 'Thank you for your review.');
            redirect(SITE_URL . '/farmer/booking_detail.php?id=' . $booking_id);
        }
    }
}

$page_title = 'Booking ' . $booking['booking_ref'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> | <?php echo PLATFORM_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/main.css">
    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>/css/dashboard.css">
</head>
<body>

<div class="dashboard-wrapper">
    <?php include 'includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php include 'includes/topbar.php'; ?>
        <div class="dashboard-content">

            <?php echo display_flash_message(); ?>

            <div class="page-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
                <div>
                    <h1>Booking <?php echo htmlspecialchars($booking['booking_ref'], ENT_QUOTES, 'UTF-8'); ?></h1>
                    <p>Submitted on <?php echo format_datetime($booking['created_at']); ?></p>
                </div>
                <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                    <span class="status-badge status-<?php echo $booking['status']; ?>" style="font-size:13px;padding:6px 14px;">
                        <?php echo ucfirst(str_replace('_', ' ', $booking['status'])); ?>
                    </span>
                    <?php if (($booking['payment_status'] ?? null) === 'pending'): ?>
                        <span id="paymentPendingBadge" class="status-badge" style="font-size:13px;padding:6px 14px;background:var(--gray-100);color:var(--gray-700);cursor:pointer;" onclick="document.getElementById('payOverlay').classList.add('is-visible')">
                            <i class="fas fa-circle-notch fa-spin"></i> Payment Pending &mdash; View Status
                        </span>
                    <?php endif; ?>
                    <?php if ($booking['status'] === 'pending'): ?>
                        <form method="POST">
                            <?php echo csrf_input_field(); ?>
                            <input type="hidden" name="action" value="cancel">
                            <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to cancel this booking?')">
                                <i class="fas fa-times"></i> Cancel Booking
                            </button>
                        </form>
                    <?php endif; ?>
                    <a href="<?php echo SITE_URL; ?>/farmer/my_bookings.php" class="btn btn-outline btn-sm">
                        <i class="fas fa-arrow-left"></i> Back
                    </a>
                </div>
            </div>

            <div class="dash-grid-2">

                <!-- Booking Details -->
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Booking Details</h3></div>
                    <div class="dash-card-body">
                        <table style="width:100%;border-collapse:collapse;">
                            <?php
                            $rows = [
                                ['Booking Type',  ucfirst($booking['booking_type'])],
                                ['Service Date',  format_date($booking['service_date'])],
                                ['Service Time',  $booking['service_time'] ?: 'Not specified'],
                                ['Duration',      $booking['duration'] ? $booking['duration'] . ($booking['booking_type'] === 'equipment' ? ' hrs/ha' : ' hrs') : 'N/A'],
                                ['District',      $booking['district'] ?: 'Not specified'],
                                ['Notes',         $booking['notes'] ?: 'None'],
                                ['Total Amount',  $booking['total_amount'] ? format_currency($booking['total_amount']) : 'Pending'],
                            ];
                            foreach ($rows as $row): ?>
                                <tr>
                                    <td style="padding:10px 0;font-size:13px;font-weight:600;color:#6b7280;width:40%;border-bottom:1px solid #f3f4f6;"><?php echo $row[0]; ?></td>
                                    <td style="padding:10px 0;font-size:14px;color:#111827;border-bottom:1px solid #f3f4f6;"><?php echo htmlspecialchars((string)$row[1], ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </table>
                    </div>
                </div>

                <!-- Service Provider -->
                <div class="dash-card">
                    <div class="dash-card-header">
                        <h3><?php echo $booking['booking_type'] === 'equipment' ? 'Equipment Details' : 'Expert Details'; ?></h3>
                    </div>
                    <div class="dash-card-body">
                        <?php if ($booking['booking_type'] === 'equipment'): ?>
                            <table style="width:100%;border-collapse:collapse;">
                                <?php
                                $rows = [
                                    ['Equipment',    $booking['equipment_name'] ?? 'N/A'],
                                    ['Type',         $booking['equipment_type'] ?? 'N/A'],
                                    ['Owner',        $booking['owner_name']     ?? 'N/A'],
                                    ['Owner Phone',  $booking['owner_phone']    ?? 'N/A'],
                                ];
                                foreach ($rows as $row): ?>
                                    <tr>
                                        <td style="padding:10px 0;font-size:13px;font-weight:600;color:#6b7280;width:40%;border-bottom:1px solid #f3f4f6;"><?php echo $row[0]; ?></td>
                                        <td style="padding:10px 0;font-size:14px;color:#111827;border-bottom:1px solid #f3f4f6;"><?php echo htmlspecialchars((string)$row[1], ENT_QUOTES, 'UTF-8'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        <?php else: ?>
                            <table style="width:100%;border-collapse:collapse;">
                                <?php
                                $rows = [
                                    ['Expert',          $booking['expert_name']    ?? 'N/A'],
                                    ['Specialization',  $booking['specialization'] ?? 'N/A'],
                                    ['Phone',           $booking['expert_phone']   ?? 'N/A'],
                                ];
                                foreach ($rows as $row): ?>
                                    <tr>
                                        <td style="padding:10px 0;font-size:13px;font-weight:600;color:#6b7280;width:40%;border-bottom:1px solid #f3f4f6;"><?php echo $row[0]; ?></td>
                                        <td style="padding:10px 0;font-size:14px;color:#111827;border-bottom:1px solid #f3f4f6;"><?php echo htmlspecialchars((string)$row[1], ENT_QUOTES, 'UTF-8'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        <?php endif; ?>

                        <?php if ($booking['agent_name']): ?>
                            <div style="margin-top:16px;padding-top:16px;border-top:1px solid #f3f4f6;">
                                <div style="font-size:12px;font-weight:600;color:#6b7280;margin-bottom:8px;">BOOKED VIA AGENT</div>
                                <div style="font-size:14px;color:#111827;font-weight:500;"><?php echo htmlspecialchars($booking['agent_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div style="font-size:13px;color:#6b7280;"><?php echo htmlspecialchars($booking['agent_phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

            <!-- Status Timeline -->
            <div class="dash-card" style="margin-bottom:24px;">
                <div class="dash-card-header"><h3>Status History</h3></div>
                <div class="dash-card-body">
                    <?php if (empty($status_log)): ?>
                        <p style="font-size:14px;color:#6b7280;">No status history recorded yet.</p>
                    <?php else: ?>
                        <div style="display:flex;flex-direction:column;gap:0;">
                            <?php foreach ($status_log as $index => $log): ?>
                                <div style="display:flex;gap:16px;padding-bottom:<?php echo $index < count($status_log) - 1 ? '20px' : '0'; ?>;">
                                    <div style="display:flex;flex-direction:column;align-items:center;">
                                        <div style="width:32px;height:32px;background:var(--green-600);border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                            <i class="fas fa-check" style="color:#fff;font-size:12px;"></i>
                                        </div>
                                        <?php if ($index < count($status_log) - 1): ?>
                                            <div style="width:2px;flex:1;background:#e5e7eb;margin-top:4px;"></div>
                                        <?php endif; ?>
                                    </div>
                                    <div style="padding-bottom:4px;">
                                        <div style="font-size:14px;font-weight:600;color:#111827;margin-bottom:2px;">
                                            <?php echo ucfirst(str_replace('_', ' ', $log['new_status'])); ?>
                                        </div>
                                        <?php if ($log['note']): ?>
                                            <div style="font-size:13px;color:#6b7280;margin-bottom:2px;"><?php echo htmlspecialchars($log['note'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php endif; ?>
                                        <div style="font-size:12px;color:#9ca3af;">
                                            <?php echo format_datetime($log['changed_at']); ?>
                                            <?php if ($log['changed_by_name']): ?>
                                                &nbsp;&bull;&nbsp;<?php echo htmlspecialchars($log['changed_by_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Review Form -->
            <?php if ($booking['status'] === 'completed' && !$existing_review): ?>
                <div class="dash-card">
                    <div class="dash-card-header"><h3>Rate This Service</h3></div>
                    <div class="dash-card-body">
                        <form method="POST" style="max-width:480px;">
                            <?php echo csrf_input_field(); ?>
                            <input type="hidden" name="action" value="review">
                            <div class="form-group">
                                <label class="form-label">Rating <span>*</span></label>
                                <div style="display:flex;gap:8px;" id="starRating">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <label style="cursor:pointer;font-size:28px;color:#d1d5db;" data-value="<?php echo $i; ?>">
                                            <input type="radio" name="rating" value="<?php echo $i; ?>" style="display:none;" required>
                                            <i class="fas fa-star"></i>
                                        </label>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="comment">Comment</label>
                                <textarea id="comment" name="comment" class="form-control" rows="3" placeholder="Share your experience with this service..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">Submit Review</button>
                        </form>
                    </div>
                </div>
            <?php elseif ($existing_review): ?>
                <div class="alert alert-success"><i class="fas fa-circle-check"></i> You have already reviewed this booking.</div>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php if (($booking['payment_status'] ?? null) === 'pending'): ?>
<!-- Payment Processing Overlay -->
<div class="pay-overlay is-visible" id="payOverlay">
    <div class="pay-card state-waiting" id="payCard">
        <button type="button" class="pay-card-close" id="payOverlayClose" title="Hide (payment will keep processing in the background)">
            <i class="fas fa-xmark"></i>
        </button>

        <!-- Waiting state -->
        <div class="pay-state pay-state-waiting">
            <div class="pay-icon-wrap">
                <div class="pay-icon-ring"></div>
                <div class="pay-icon-ring"></div>
                <div class="pay-icon-circle"><i class="fas fa-mobile-screen-button"></i></div>
            </div>
            <div class="pay-title">Confirming Your Payment</div>
            <div class="pay-subtitle">We sent a mobile money request to your phone for booking <strong><?php echo htmlspecialchars($booking['booking_ref'], ENT_QUOTES, 'UTF-8'); ?></strong>.</div>
            <div class="pay-instruction">
                <i class="fas fa-circle-info"></i>
                <span>If you did not see the prompt, dial <strong>*182*7*1#</strong> on your phone to check your pending transactions and approve the payment.</span>
            </div>
            <div class="pay-status-row">
                <span class="pay-dots"><span></span><span></span><span></span></span>
                <span>Waiting for approval</span>
                <span class="pay-timer" id="payTimer">00:00</span>
            </div>
            <span class="pay-recheck-link" id="payRecheckLink">Check status now</span>
        </div>

        <!-- Success state -->
        <div class="pay-state pay-state-success" style="display:none;">
            <div class="pay-icon-wrap">
                <div class="pay-icon-ring"></div>
                <div class="pay-icon-circle"><i class="fas fa-check"></i></div>
            </div>
            <div class="pay-title">Payment Confirmed</div>
            <div class="pay-subtitle">Your payment for booking <strong><?php echo htmlspecialchars($booking['booking_ref'], ENT_QUOTES, 'UTF-8'); ?></strong> was received. This booking is now active.</div>
            <div class="pay-actions">
                <button type="button" class="btn btn-primary" id="paySuccessContinue">
                    <i class="fas fa-arrow-right"></i> View Booking
                </button>
            </div>
        </div>

        <!-- Failed state -->
        <div class="pay-state pay-state-failed" style="display:none;">
            <div class="pay-icon-wrap">
                <div class="pay-icon-circle"><i class="fas fa-xmark"></i></div>
            </div>
            <div class="pay-title">Payment Could Not Be Completed</div>
            <div class="pay-subtitle">Your mobile money payment was not approved or was declined. No funds were deducted.</div>
            <div class="pay-actions">
                <a href="<?php echo SITE_URL; ?>/farmer/my_bookings.php" class="btn btn-outline">
                    <i class="fas fa-arrow-left"></i> My Bookings
                </a>
            </div>
        </div>

        <!-- Timeout state -->
        <div class="pay-state pay-state-timeout" style="display:none;">
            <div class="pay-icon-wrap">
                <div class="pay-icon-circle"><i class="fas fa-clock"></i></div>
            </div>
            <div class="pay-title">Still Processing</div>
            <div class="pay-subtitle">This is taking longer than expected. If you approved the payment on your phone, refresh this page in a moment to see the update.</div>
            <div class="pay-actions">
                <button type="button" class="btn btn-primary" onclick="window.location.reload()">
                    <i class="fas fa-rotate-right"></i> Refresh Page
                </button>
                <button type="button" class="btn btn-outline" id="payTimeoutClose">
                    <i class="fas fa-xmark"></i> Close
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
document.querySelectorAll('#starRating label').forEach(function(label) {
    label.addEventListener('click', function() {
        var val = parseInt(this.getAttribute('data-value'));
        document.querySelectorAll('#starRating label').forEach(function(l, i) {
            l.style.color = i < val ? '#eab308' : '#d1d5db';
        });
        document.querySelector('input[name="rating"][value="' + val + '"]').checked = true;
    });
    label.addEventListener('mouseover', function() {
        var val = parseInt(this.getAttribute('data-value'));
        document.querySelectorAll('#starRating label').forEach(function(l, i) {
            l.style.color = i < val ? '#eab308' : '#d1d5db';
        });
    });
});
document.getElementById('starRating').addEventListener('mouseleave', function() {
    var checked = document.querySelector('input[name="rating"]:checked');
    var val = checked ? parseInt(checked.value) : 0;
    document.querySelectorAll('#starRating label').forEach(function(l, i) {
        l.style.color = i < val ? '#eab308' : '#d1d5db';
    });
});

<?php if (($booking['payment_status'] ?? null) === 'pending'): ?>
(function() {
    var bookingId    = <?php echo (int) $booking['id']; ?>;
    var pollInterval = 5000;
    var maxAttempts  = 24; // ~2 minutes
    var attempts     = 0;
    var secondsElapsed = 0;
    var pollTimer, clockTimer;

    var overlay  = document.getElementById('payOverlay');
    var card     = document.getElementById('payCard');
    var timerEl  = document.getElementById('payTimer');

    function showState(state) {
        card.className = 'pay-card state-' + state;
        document.querySelectorAll('.pay-state').forEach(function(el) { el.style.display = 'none'; });
        var target = document.querySelector('.pay-state-' + state);
        if (target) target.style.display = 'block';
    }

    function formatTime(totalSeconds) {
        var m = Math.floor(totalSeconds / 60);
        var s = totalSeconds % 60;
        return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
    }

    function startClock() {
        clockTimer = setInterval(function() {
            secondsElapsed++;
            if (timerEl) timerEl.textContent = formatTime(secondsElapsed);
        }, 1000);
    }

    function stopTimers() {
        clearInterval(clockTimer);
        clearTimeout(pollTimer);
    }

    function checkPayment(manual) {
        attempts++;
        fetch('<?php echo SITE_URL; ?>/farmer/ajax_check_payment.php?booking_id=' + bookingId)
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (data.status === 'paid') {
                    stopTimers();
                    showState('success');
                    return;
                }
                if (data.status === 'failed') {
                    stopTimers();
                    showState('failed');
                    return;
                }
                if (attempts < maxAttempts) {
                    pollTimer = setTimeout(checkPayment, pollInterval);
                } else {
                    stopTimers();
                    showState('timeout');
                }
            })
            .catch(function() {
                if (attempts < maxAttempts) {
                    pollTimer = setTimeout(checkPayment, pollInterval);
                }
            });
    }

    document.getElementById('payOverlayClose').addEventListener('click', function() {
        overlay.classList.remove('is-visible');
    });

    document.getElementById('payRecheckLink').addEventListener('click', function() {
        this.textContent = 'Checking...';
        var self = this;
        clearTimeout(pollTimer);
        checkPayment(true);
        setTimeout(function() { self.textContent = 'Check status now'; }, 1500);
    });

    document.getElementById('paySuccessContinue').addEventListener('click', function() {
        window.location.reload();
    });

    var timeoutCloseBtn = document.getElementById('payTimeoutClose');
    if (timeoutCloseBtn) {
        timeoutCloseBtn.addEventListener('click', function() {
            overlay.classList.remove('is-visible');
        });
    }

    startClock();
    pollTimer = setTimeout(checkPayment, pollInterval);
})();
<?php endif; ?>
</script>

<?php include 'includes/dashboard_footer.php'; ?>