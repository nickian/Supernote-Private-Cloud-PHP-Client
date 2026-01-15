<?php
/**
 * Supernote Private Cloud API Client - Token Caching Example
 *
 * This example demonstrates how to implement token caching for:
 * - Long-running scripts
 * - Cron jobs
 * - Repeated API calls
 *
 * Benefits:
 * - Avoids unnecessary login requests
 * - Faster execution (tokens valid for ~30 days)
 * - Automatic token refresh when expired
 */

require_once __DIR__ . '/SupernotePrivateCloud.php';

/**
 * Get a Supernote client with automatic token caching
 *
 * @param string $baseUrl Supernote server URL
 * @param string $email Account email
 * @param string $password Account password
 * @return SupernotePrivateCloud Authenticated client instance
 */
function getSupernoteClient(string $baseUrl, string $email, string $password): SupernotePrivateCloud
{
    $tokenFile = '/tmp/.supernote_token';

    // Try to load cached token
    if (file_exists($tokenFile)) {
        $cachedToken = trim(file_get_contents($tokenFile));
        $cloud = new SupernotePrivateCloud($baseUrl, $cachedToken);

        if ($cloud->isTokenValid()) {
            return $cloud;
        }
    }

    // Token missing or expired, login fresh
    $cloud = new SupernotePrivateCloud($baseUrl);
    $cloud->login($email, $password);

    // Cache the new token
    file_put_contents($tokenFile, $cloud->getAccessToken());
    chmod($tokenFile, 0600); // Secure the file

    return $cloud;
}

// Usage example:
$cloud = getSupernoteClient(
    'http://192.168.50.168:8080',
    'your@email.com',
    'your_password'
);

// Now use the client for your operations
// $cloud->upload('/path/to/file.pdf', $directoryId);
