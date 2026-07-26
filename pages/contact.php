<?php
require_once '../includes/bootstrap.php';

$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $name    = sanitize_input($_POST['name']    ?? '');
        $email   = sanitize_email($_POST['email']   ?? '');
        $phone   = sanitize_input($_POST['phone']   ?? '');
        $subject = sanitize_input($_POST['subject'] ?? '');
        $message = sanitize_input($_POST['message'] ?? '');

        if (empty($name) || empty($email) || empty($message)) {
            $error = 'Name, email, and message are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            // Contact form submissions will be handled via PHPMailer in Step 14
            $success = 'Thank you for your message. Our team will get back to you within 24 hours.';
        }
    }
}

$page_title = 'Contact Us';
include '../includes/header.php';
?>

<?php include '../includes/navbar.php'; ?>

<div class="page-banner">
    <div class="container">
        <h1>Contact Us</h1>
        <p>We are here to help. Get in touch with our team</p>
    </div>
</div>

<div class="container">
    <div class="page-body">
        <div class="contact-grid">

            <div class="contact-info">
                <h2>Get In Touch</h2>
                <p>Have questions about NTIZA? Want to become a partner? Our team is ready to assist you.</p>
                <div class="contact-items">
                    <div class="contact-item">
                        <div class="contact-item-icon"><i class="fas fa-envelope"></i></div>
                        <div>
                            <h3>Email</h3>
                            <p><?php echo PLATFORM_EMAIL; ?><br>support@ntiza.com</p>
                        </div>
                    </div>
                    <div class="contact-item">
                        <div class="contact-item-icon"><i class="fas fa-phone"></i></div>
                        <div>
                            <h3>Phone</h3>
                            <p><?php echo PLATFORM_PHONE; ?><br>+250 788 654 321</p>
                        </div>
                    </div>
                    <div class="contact-item">
                        <div class="contact-item-icon"><i class="fas fa-location-dot"></i></div>
                        <div>
                            <h3>Address</h3>
                            <p>KG 11 Ave, Kigali<br>Kigali, Rwanda</p>
                        </div>
                    </div>
                    <div class="contact-item">
                        <div class="contact-item-icon"><i class="fas fa-clock"></i></div>
                        <div>
                            <h3>Business Hours</h3>
                            <p>Monday - Friday: 8:00 AM - 6:00 PM<br>Saturday: 9:00 AM - 2:00 PM<br>Sunday: Closed</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="contact-form-card">
                <h3>Send Us a Message</h3>

                <?php if ($success): ?>
                    <div class="alert alert-success"><i class="fas fa-circle-check"></i><?php echo $success; ?></div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="alert alert-error"><i class="fas fa-circle-exclamation"></i><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>

                <form method="POST" action="" novalidate>
                    <?php echo csrf_input_field(); ?>
                    <div class="form-group">
                        <label class="form-label" for="name">Full Name <span>*</span></label>
                        <input type="text" id="name" name="name" class="form-control" placeholder="Enter your name" value="<?php echo htmlspecialchars($_POST['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="email">Email <span>*</span></label>
                        <input type="email" id="email" name="email" class="form-control" placeholder="Enter your email" value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" class="form-control" placeholder="Enter your phone number" value="<?php echo htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="subject">Subject</label>
                        <select id="subject" name="subject" class="form-control">
                            <option>General Inquiry</option>
                            <option>Equipment Booking</option>
                            <option>Expert Consultation</option>
                            <option>Become a Partner</option>
                            <option>Technical Support</option>
                            <option>Other</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="message">Message <span>*</span></label>
                        <textarea id="message" name="message" class="form-control" rows="5" placeholder="Tell us how we can help you" required><?php echo htmlspecialchars($_POST['message'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block btn-lg">
                        Send Message
                    </button>
                </form>
            </div>

        </div>
    </div>
</div>

<?php include '../includes/public_footer.php'; ?>
<?php include '../includes/footer.php'; ?>