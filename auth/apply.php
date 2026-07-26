<?php
require_once '../includes/bootstrap.php';

if (is_logged_in()) {
    redirect(get_dashboard_url($_SESSION['user_role']));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $type      = sanitize_input($_POST['applicant_type'] ?? '');
        $full_name = sanitize_input($_POST['full_name']      ?? '');
        $email     = sanitize_email($_POST['email']          ?? '');
        $phone     = sanitize_input($_POST['phone']          ?? '');
        $district  = sanitize_input($_POST['district']       ?? '');
        $details   = sanitize_input($_POST['details']        ?? '');

        $valid_types = ['owner', 'expert', 'agent'];

        if (!in_array($type, $valid_types)) {
            $error = 'Please select a valid application type.';
        } elseif (empty($full_name) || empty($email) || empty($phone) || empty($details)) {
            $error = 'All required fields must be filled.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            $pdo  = get_db_connection();
            $stmt = $pdo->prepare('
                SELECT id FROM applications
                WHERE email = ? AND applicant_type = ?
                LIMIT 1
            ');
            $stmt->execute([$email, $type]);

            if ($stmt->fetch()) {
                $error = 'An application with this email already exists for this role.';
            } else {
                $document_path = null;

                if (!empty($_FILES['document']['tmp_name'])) {
                    $document_path = handle_file_upload(
                        $_FILES['document'],
                        'documents',
                        ALLOWED_DOC_TYPES
                    );

                    if (!$document_path) {
                        $error = 'Document upload failed. Only PDF files under 5MB are allowed.';
                    }
                }

                if (empty($error)) {
                    try {
                        $stmt = $pdo->prepare('
                            INSERT INTO applications
                                (applicant_type, full_name, email, phone,
                                 district, details, document_path, status)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ');
                        $stmt->execute([
                            $type,
                            $full_name,
                            $email,
                            $phone,
                            $district,
                            $details,
                            $document_path,
                            'pending'
                        ]);

                        // ----------------------------------------------------
                        // Send confirmation email to the applicant
                        // ----------------------------------------------------
                        email_application_submitted($email, $full_name, $type);

                        // ----------------------------------------------------
                        // Send alert email to the admin
                        // ----------------------------------------------------
                        email_admin_new_application($full_name, $email, $type);

                        set_flash_message(
                            'success',
                            'Your application has been submitted successfully. ' .
                            'Please check your email for a confirmation. ' .
                            'Our team will review your application and contact you within 2 to 3 business days.'
                        );
                        redirect(SITE_URL . '/auth/apply.php?submitted=1');

                    } catch (Exception $e) {
                        error_log('Application submission error: ' . $e->getMessage());
                        $error = 'Submission failed. Please try again.';
                    }
                }
            }
        }
    }
}

$page_title = 'Submit Application';
include '../includes/header.php';
?>

<div class="auth-page">

    <?php include '../includes/navbar.php'; ?>

    <div class="auth-body">
        <div class="auth-card">

            <div class="auth-card-header">
                <div class="brand-logo">N</div>
                <h1>Submit an Application</h1>
                <p>For Equipment Owners, Agricultural Experts, and Booking Agents</p>
            </div>

            <?php if (isset($_GET['submitted'])): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    Application submitted successfully. Check your email for confirmation.
                    Our team will review and contact you within 2 to 3 business days.
                </div>
            <?php endif; ?>

            <?php echo display_flash_message(); ?>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-circle-exclamation"></i>
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" enctype="multipart/form-data" novalidate>
                <?php echo csrf_input_field(); ?>

                <div class="form-group">
                    <label class="form-label">Application Type <span>*</span></label>
                    <div class="role-selector" style="grid-template-columns: 1fr 1fr 1fr;">

                        <div class="role-option <?php echo (($_POST['applicant_type'] ?? '') === 'owner') ? 'selected' : ''; ?>"
                            onclick="selectApplicantType('owner', this)">
                            <i class="fas fa-gear"></i>
                            <span>Equipment Owner</span>
                        </div>

                        <div class="role-option <?php echo (($_POST['applicant_type'] ?? '') === 'expert') ? 'selected' : ''; ?>"
                            onclick="selectApplicantType('expert', this)">
                            <i class="fas fa-user-tie"></i>
                            <span>Agri Expert</span>
                        </div>

                        <div class="role-option <?php echo (($_POST['applicant_type'] ?? '') === 'agent') ? 'selected' : ''; ?>"
                            onclick="selectApplicantType('agent', this)">
                            <i class="fas fa-handshake"></i>
                            <span>Booking Agent</span>
                        </div>

                    </div>
                    <input type="hidden" name="applicant_type" id="applicant_type"
                        value="<?php echo htmlspecialchars($_POST['applicant_type'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <p class="form-hint">Select the role you are applying for.</p>
                </div>

                <div class="form-group">
                    <label class="form-label" for="full_name">Full Name <span>*</span></label>
                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        class="form-control"
                        placeholder="Your full name"
                        value="<?php echo htmlspecialchars($_POST['full_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">Email Address <span>*</span></label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        placeholder="you@example.com"
                        value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="phone">Phone Number <span>*</span></label>
                    <input
                        type="tel"
                        id="phone"
                        name="phone"
                        class="form-control"
                        placeholder="+250 7XX XXX XXX"
                        value="<?php echo htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="district">District</label>
                    <input
                        type="text"
                        id="district"
                        name="district"
                        class="form-control"
                        placeholder="e.g. Kigali, Huye, Musanze"
                        value="<?php echo htmlspecialchars($_POST['district'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="form-group">
                    <label class="form-label" for="details">
                        Professional Background / Business Description <span>*</span>
                    </label>
                    <textarea
                        id="details"
                        name="details"
                        class="form-control"
                        rows="5"
                        placeholder="Describe your experience, equipment you own, or professional qualifications..."
                        required><?php echo htmlspecialchars($_POST['details'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                    <p class="form-hint">
                        Equipment Owners: list the machinery you own and your service area.
                        Experts: describe your qualifications and specialization.
                        Agents: describe your area of operation and experience.
                    </p>
                </div>

                <div class="form-group">
                    <label class="form-label" for="document">Supporting Document</label>
                    <input
                        type="file"
                        id="document"
                        name="document"
                        class="form-control"
                        accept=".pdf">
                    <p class="form-hint">
                        Upload a PDF such as a national ID, professional certificate,
                        or business registration. Maximum 5MB.
                    </p>
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg">
                    Submit Application
                </button>

            </form>

            <div class="auth-card-footer">
                Already have an account?
                <a href="<?php echo SITE_URL; ?>/auth/login.php">Sign in here</a>
            </div>

        </div>
    </div>

</div>

<script>
function selectApplicantType(type, element) {
    document.querySelectorAll('.role-option').forEach(function (o) {
        o.classList.remove('selected');
    });
    element.classList.add('selected');
    document.getElementById('applicant_type').value = type;
}
</script>

<?php include '../includes/footer.php'; ?>