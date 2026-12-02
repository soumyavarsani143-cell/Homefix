<?php
/**
 * HomeFix - Service Provider Authentication Endpoint Wrapper
 * 
 * Safely delegates legacy provider authentication requests to the unified
 * authentication backend (customer_login.php).
 * Preserves POST request data, HTTP request methods, JSON response formatting,
 * and locked migrated account protections.
 */
require __DIR__ . '/customer_login.php';
