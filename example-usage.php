<?php
/**
 * Supernote Private Cloud API Client - Usage Example
 *
 * This example demonstrates how to:
 * - Login with email/password
 * - Check storage capacity
 * - List directories
 * - Find directories by path
 * - Upload files
 */

require_once __DIR__ . '/SupernotePrivateCloud.php';

// Configuration
$baseUrl = 'http://192.168.50.168:8080';

// Option 1: Login with credentials
$email = 'your@email.com';
$password = 'your_plaintext_password';

// Option 2: Use existing token (faster, skip login)
// $existingToken = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...';

try {
    // Initialize client
    $cloud = new SupernotePrivateCloud($baseUrl);

    // Login to get token
    echo "Logging in...\n";
    $loginResult = $cloud->login($email, $password);
    echo "Login successful! Token valid for ~30 days.\n";
    echo "User ID: {$loginResult['userId']}\n\n";

    // Optionally save token for reuse:
    // file_put_contents('.supernote_token', $cloud->getAccessToken());

    // Check capacity
    echo "Checking capacity...\n";
    $capacity = $cloud->checkCapacity();
    print_r($capacity);

    // List root directory to see available folders
    echo "\nListing root directory...\n";
    $root = $cloud->listDirectory('0');
    foreach ($root['data']['data'] ?? [] as $item) {
        $type = ($item['isFolder'] ?? false) ? '📁' : '📄';
        echo "  {$type} {$item['fileName']} (ID: {$item['id']})\n";
    }

    // Find the NOTE/Note directory
    echo "\nFinding NOTE/Note directory...\n";
    $noteDir = $cloud->findDirectoryByPath('NOTE/Note');
    echo "Directory ID: {$noteDir}\n";

    // Upload a file
    // $result = $cloud->upload('/path/to/your/file.pdf', $noteDir);
    // print_r($result);

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
