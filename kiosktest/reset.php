<?php
// Clears the customer's kiosk cart and returns to the Start screen (used by the idle reset in assets/idle.js).
// Orders already checked out are saved in the database and are not touched.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
unset($_SESSION['kiosk_cart'], $_SESSION['kiosk_cart_message']);

header('Location: landing.php', true, 302);
exit;
