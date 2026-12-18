/**
 * js/auth_feedback.js
 * بيعرض رسائل الـ PHP (اللي جاية في الـ URL) جوه divs الموجودة أصلاً في الصفحات:
 *   #js-login-feedback  و  #js-register-feedback
 * الاستخدام: <script src="js/auth_feedback.js"></script> قبل </body> في login.html و register.html
 */
(function () {
  var messages = {
    empty_fields:        'Please fill in all required fields.',
    invalid_email:       'Please enter a valid email address.',
    short_password:      'Password must be at least 8 characters.',
    password_mismatch:   'Passwords do not match.',
    email_taken:         'This email is already registered.',
    too_long:            'One of the fields is too long.',
    invalid_credentials: 'Incorrect email or password.',
    login_required:      'Please sign in to continue.',
    server_error:        'Something went wrong. Please try again.'
  };

  var params = new URLSearchParams(window.location.search);
  var box = document.getElementById('js-login-feedback') ||
            document.getElementById('js-register-feedback');
  if (!box) return;

  var error = params.get('error');
  if (error) {
    box.textContent = messages[error] || messages.server_error;
  } else if (params.get('registered')) {
    box.style.color = 'green';
    box.textContent = 'Account created successfully. You can sign in now.';
  } else if (params.get('loggedout')) {
    box.style.color = 'green';
    box.textContent = 'You have been signed out.';
  }
})();
