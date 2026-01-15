<?php
/**
 * Supernote Private Cloud API Client
 * 
 * Enables programmatic file uploads to your self-hosted Supernote Private Cloud.
 * 
 * Usage with login:
 *   $cloud = new SupernotePrivateCloud('http://192.168.50.168:8080');
 *   $cloud->login('user@example.com', 'yourpassword');
 *   $cloud->upload('/path/to/file.pdf', 'directoryId');
 * 
 * Usage with existing token:
 *   $cloud = new SupernotePrivateCloud('http://192.168.50.168:8080', 'YOUR_JWT_TOKEN');
 *   $cloud->upload('/path/to/file.pdf', 'directoryId');
 */

class SupernotePrivateCloud
{
    private string $baseUrl;
    private string $accessToken = '';
    private string $userId = '';

    /**
     * @param string $baseUrl The Supernote Private Cloud server URL
     * @param string|null $accessToken Optional JWT token (or use login() method)
     */
    public function __construct(string $baseUrl, ?string $accessToken = null)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        
        if ($accessToken) {
            $this->accessToken = $accessToken;
            $this->userId = $this->extractUserId($accessToken);
        }
    }

    /**
     * Login to get a fresh JWT token
     * 
     * Two-step process:
     * 1. Request randomCode from server
     * 2. Hash password with randomCode and submit login
     * 
     * @param string $email Your Supernote account email
     * @param string $password Your plaintext password
     * @return array Login response with token info
     */
    public function login(string $email, string $password): array
    {
        // Step 1: Get random code from server
        $randomCodeResponse = $this->getRandomCode($email);
        
        if (empty($randomCodeResponse['randomCode'])) {
            throw new Exception('Failed to get random code: ' . json_encode($randomCodeResponse));
        }
        
        $randomCode = $randomCodeResponse['randomCode'];
        $timestamp = $randomCodeResponse['timestamp'];
        
        // Step 2: Hash password: MD5(password) then SHA256(md5 + randomCode)
        $md5Password = md5($password);
        $hashedPassword = hash('sha256', $md5Password . $randomCode);
        
        $payload = [
            'countryCode' => null,
            'account' => $email,
            'password' => $hashedPassword,
            'browser' => 'PHP-Client',
            'equipment' => '1',
            'loginMethod' => '1',
            'timestamp' => $timestamp,
            'language' => 'en',
        ];

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $this->baseUrl . '/api/official/user/account/login/new',
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json, text/plain, */*',
                'Content-Type: application/json',
                'withCredentials: true',
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new Exception("Login cURL error: $error");
        }

        $data = json_decode($response, true);
        
        if ($httpCode !== 200 || empty($data['success']) || empty($data['token'])) {
            throw new Exception('Login failed: ' . ($data['errorMsg'] ?? $response));
        }

        // Store the token for subsequent requests
        $this->accessToken = $data['token'];
        $this->userId = $this->extractUserId($data['token']);

        return [
            'success' => true,
            'token' => $data['token'],
            'userId' => $this->userId,
            'isBind' => $data['isBind'] ?? null,
        ];
    }

    /**
     * Get random code for login (step 1 of login process)
     */
    private function getRandomCode(string $email): array
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $this->baseUrl . '/api/official/user/query/random/code',
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                'countryCode' => null,
                'account' => $email,
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json, text/plain, */*',
                'Content-Type: application/json',
                'withCredentials: true',
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new Exception("Random code cURL error: $error");
        }

        $data = json_decode($response, true);
        
        if ($httpCode !== 200 || empty($data['success'])) {
            throw new Exception('Failed to get random code: ' . ($data['errorMsg'] ?? $response));
        }

        return $data;
    }

    /**
     * Get the current access token (useful for caching)
     */
    public function getAccessToken(): string
    {
        return $this->accessToken;
    }

    /**
     * Check if we have a valid (non-expired) token
     */
    public function isTokenValid(): bool
    {
        if (empty($this->accessToken)) {
            return false;
        }
        
        try {
            $parts = explode('.', $this->accessToken);
            if (count($parts) !== 3) {
                return false;
            }
            
            $payload = json_decode(base64_decode($parts[1]), true);
            $exp = $payload['exp'] ?? 0;
            
            // Check if token expires in more than 1 hour (buffer time)
            return $exp > (time() + 3600);
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Extract userId from JWT token
     */
    private function extractUserId(string $jwt): string
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new Exception('Invalid JWT token format');
        }
        $payload = json_decode(base64_decode($parts[1]), true);
        return $payload['userId'] ?? '';
    }

    /**
     * Generate nonce for /apply endpoint (format: {random10digits}{timestamp})
     */
    private function generateApplyNonce(string $timestamp): string
    {
        $random = str_pad((string)mt_rand(0, 9999999999), 10, '0', STR_PAD_LEFT);
        return $random . $timestamp;
    }

    /**
     * Make HTTP request with authentication
     */
    private function request(string $method, string $endpoint, ?array $data = null, array $extraHeaders = []): array
    {
        $url = $this->baseUrl . $endpoint;
        $timestamp = (string)(int)(microtime(true) * 1000);
        
        $headers = [
            'Accept: application/json, text/plain, */*',
            'Content-Type: application/json',
            'x-access-token: ' . $this->accessToken,
            'withCredentials: true',
        ];
        
        // Add nonce/timestamp headers for endpoints that require them
        if (strpos($endpoint, '/api/file/upload/apply') !== false) {
            $headers[] = 'timestamp: ' . $timestamp;
            $headers[] = 'nonce: ' . $this->generateApplyNonce($timestamp);
        }
        
        $headers = array_merge($headers, $extraHeaders);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data ? json_encode($data) : '');
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new Exception("cURL error: $error");
        }

        return [
            'code' => $httpCode,
            'data' => json_decode($response, true) ?? $response,
        ];
    }

    /**
     * Upload file to OSS using the pre-signed URL
     */
    private function uploadToOss(string $uploadUrl, string $filePath): array
    {
        $ch = curl_init();
        
        $cfile = new CURLFile(
            $filePath,
            mime_content_type($filePath) ?: 'application/octet-stream',
            basename($filePath)
        );

        curl_setopt_array($ch, [
            CURLOPT_URL => $uploadUrl,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => ['file' => $cfile],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER => [
                'Accept: */*',
                'x-access-token: ' . $this->accessToken,
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        return [
            'code' => $httpCode,
            'data' => json_decode($response, true) ?? $response,
            'error' => $error,
        ];
    }

    /**
     * List contents of a directory
     * 
     * @param string $directoryId Use '0' for root directory
     * @return array Directory listing with file/folder info
     */
    public function listDirectory(string $directoryId = '0'): array
    {
        return $this->request('POST', '/api/file/list/query', [
            'directoryId' => $directoryId,
            'pageNo' => 1,
            'pageSize' => 100,
            'order' => 'time',
            'sequence' => 'desc',
        ]);
    }

    /**
     * Check available storage capacity
     */
    public function checkCapacity(): array
    {
        return $this->request('POST', '/api/file/capacity/query');
    }

    /**
     * Upload a file to the Supernote Private Cloud
     * 
     * @param string $localFilePath Path to the local file
     * @param string $directoryId Target directory ID (get from listDirectory)
     * @param string|null $remoteName Optional: rename file on upload
     * @return array Upload result with apply, oss, and finish responses
     */
    public function upload(string $localFilePath, string $directoryId, ?string $remoteName = null): array
    {
        if (!file_exists($localFilePath)) {
            throw new Exception("File not found: $localFilePath");
        }

        $fileName = $remoteName ?? basename($localFilePath);
        $fileSize = filesize($localFilePath);
        $md5 = md5_file($localFilePath);

        // Step 1: Request upload permission (server generates signed URL)
        $applyResponse = $this->request('POST', '/api/file/upload/apply', [
            'size' => $fileSize,
            'fileName' => $fileName,
            'directoryId' => $directoryId,
            'md5' => $md5,
        ]);

        if ($applyResponse['code'] !== 200 || empty($applyResponse['data']['success'])) {
            throw new Exception('Upload apply failed: ' . json_encode($applyResponse));
        }

        $applyData = $applyResponse['data'];
        
        // The server returns the full signed URL - no client-side signing needed!
        $uploadUrl = $applyData['fullUploadUrl'] ?? null;
        $innerName = $applyData['innerName'] ?? $fileName;
        
        if (!$uploadUrl) {
            throw new Exception('No fullUploadUrl returned from apply. Response: ' . json_encode($applyData));
        }

        // Step 2: Upload file to the signed URL
        $ossResponse = $this->uploadToOss($uploadUrl, $localFilePath);
        
        if ($ossResponse['code'] !== 200) {
            throw new Exception('OSS upload failed: ' . json_encode($ossResponse));
        }

        // Step 3: Confirm upload completion
        $finishResponse = $this->request('POST', '/api/file/upload/finish', [
            'directoryId' => $directoryId,
            'fileName' => $fileName,
            'fileSize' => $fileSize,
            'innerName' => $innerName,
            'md5' => $md5,
        ]);

        return [
            'success' => true,
            'apply' => $applyResponse,
            'oss' => $ossResponse,
            'finish' => $finishResponse,
        ];
    }

    /**
     * Find a directory by path (e.g., "Note" or "Document")
     * 
     * @param string $path Directory path like "Note" or "Document/MyFolder"
     * @return string|null Directory ID or null if not found
     */
    public function findDirectoryByPath(string $path): ?string
    {
        $parts = array_filter(explode('/', $path));
        $currentId = '0';
        
        foreach ($parts as $folderName) {
            $listing = $this->listDirectory($currentId);
            $found = false;
            
            foreach ($listing['data']['userFileVOList'] ?? [] as $item) {
                if ($item['fileName'] === $folderName && ($item['isFolder'] ?? '') === 'Y') {
                    $currentId = $item['id'];
                    $found = true;
                    break;
                }
            }
            
            if (!$found) {
                return null;
            }
        }
        
        return $currentId;
    }
}