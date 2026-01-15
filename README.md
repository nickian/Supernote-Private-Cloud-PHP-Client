# Supernote Private Cloud PHP Client

A PHP client for interacting with the Supernote Private Cloud API, enabling programmatic file uploads, directory listing, and authentication.

## Installation

Simply include the `SupernotePrivateCloud.php` file in your project:

```php
require_once 'SupernotePrivateCloud.php';
```

**Requirements:**
- PHP 7.4+
- cURL extension enabled

## Quick Start

```php
<?php
require_once 'SupernotePrivateCloud.php';

// Initialize and login
$cloud = new SupernotePrivateCloud('http://192.168.50.168:8080');
$cloud->login('your@email.com', 'your_password');

// Find the Document folder
$docDir = $cloud->findDirectoryByPath('Document');

// Upload a file
$result = $cloud->upload('/path/to/file.pdf', $docDir);
print_r($result);
```

## API Reference

### Constructor

```php
$cloud = new SupernotePrivateCloud(string $baseUrl, ?string $accessToken = null)
```

| Parameter | Type | Description |
|-----------|------|-------------|
| `$baseUrl` | string | The Supernote Private Cloud server URL (e.g., `http://192.168.50.168:8080`) |
| `$accessToken` | string\|null | Optional JWT token. If not provided, use `login()` method |

---

### login()

Authenticates with the server and stores the JWT token for subsequent requests.

```php
$result = $cloud->login(string $email, string $password): array
```

| Parameter | Type | Description |
|-----------|------|-------------|
| `$email` | string | Your Supernote account email |
| `$password` | string | Your plaintext password |

**Returns:** Array with `success`, `token`, `userId`, and `isBind` fields.

**Example:**
```php
$result = $cloud->login('nick@example.com', 'mypassword');
echo "Logged in! User ID: " . $result['userId'];
```

---

### listDirectory()

Lists contents of a directory.

```php
$listing = $cloud->listDirectory(string $directoryId = '0'): array
```

| Parameter | Type | Description |
|-----------|------|-------------|
| `$directoryId` | string | Directory ID to list. Use `'0'` for root directory |

**Returns:** Array with `code` and `data` containing `userFileVOList` array of files/folders.

**Example:**
```php
$root = $cloud->listDirectory('0');
foreach ($root['data']['userFileVOList'] as $item) {
    $type = ($item['isFolder'] === 'Y') ? '📁' : '📄';
    echo "{$type} {$item['fileName']} (ID: {$item['id']})\n";
}
```

**Output:**
```
📁 Note (ID: 778507258886619136)
📁 Document (ID: 778507258773372928)
📁 Inbox (ID: 778507258991476736)
📁 Export (ID: 778507258945339392)
📁 Screenshot (ID: 778507258966310912)
📁 Mystyle (ID: 778507258915979264)
```

---

### findDirectoryByPath()

Finds a directory ID by its path name.

```php
$dirId = $cloud->findDirectoryByPath(string $path): ?string
```

| Parameter | Type | Description |
|-----------|------|-------------|
| `$path` | string | Directory path like `"Document"` or `"Document/Subfolder"` |

**Returns:** Directory ID string, or `null` if not found.

**Example:**
```php
$docDir = $cloud->findDirectoryByPath('Document');
// Returns: "778507258773372928"

$noteDir = $cloud->findDirectoryByPath('Note');
// Returns: "778507258886619136"
```

---

### upload()

Uploads a file to the Supernote Private Cloud.

```php
$result = $cloud->upload(string $localFilePath, string $directoryId, ?string $remoteName = null): array
```

| Parameter | Type | Description |
|-----------|------|-------------|
| `$localFilePath` | string | Path to the local file |
| `$directoryId` | string | Target directory ID (get from `listDirectory()` or `findDirectoryByPath()`) |
| `$remoteName` | string\|null | Optional: rename file on upload |

**Returns:** Array with `success`, `apply`, `oss`, and `finish` response data.

**Example:**
```php
$docDir = $cloud->findDirectoryByPath('Document');
$result = $cloud->upload('/home/user/report.pdf', $docDir);

if ($result['success']) {
    echo "Upload complete!";
}
```

---

### checkCapacity()

Checks available storage capacity.

```php
$capacity = $cloud->checkCapacity(): array
```

**Returns:** Array with capacity information.

---

### getAccessToken()

Returns the current JWT access token (useful for caching).

```php
$token = $cloud->getAccessToken(): string
```

---

### isTokenValid()

Checks if the current token is valid and not expired (with 1-hour buffer).

```php
$valid = $cloud->isTokenValid(): bool
```

---

## Token Caching Example

For scripts that run frequently, you can cache the token to avoid logging in every time:

```php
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

// Usage:
$cloud = getSupernoteClient(
    'http://192.168.50.168:8080',
    'your@email.com',
    'your_password'
);
```

---

## Directory Structure

The Supernote Private Cloud has the following default folders:

| Folder | Description |
|--------|-------------|
| `Document` | PDF and document storage |
| `Note` | Handwritten notes |
| `Inbox` | Incoming files |
| `Export` | Exported content |
| `Screenshot` | Screenshots |
| `Mystyle` | Custom styles |

---

# Reverse Engineering Documentation

This section documents how the Supernote Private Cloud API was reverse-engineered using browser DevTools.

## Tools Used

- **Chrome DevTools** - Network tab for capturing requests, Sources tab for debugging JavaScript
- **cURL** - Testing API endpoints
- **PHP** - Implementing the client

## Discovery Process

### Step 1: Capturing Network Traffic

The first step was opening Chrome DevTools (F12) and monitoring the Network tab while using the Supernote Private Cloud web interface. All API requests were captured by:

1. Right-clicking on requests → "Copy as cURL"
2. Examining request/response headers and bodies
3. Identifying patterns in authentication and data flow

### Step 2: Understanding the Upload Flow

By uploading a file through the web interface, we discovered a **three-phase upload workflow**:

```
1. POST /api/file/upload/apply    → Request upload permission
2. POST /api/oss/upload           → Upload the actual file  
3. POST /api/file/upload/finish   → Confirm completion
```

**Key Discovery:** The `/api/file/upload/apply` endpoint returns a pre-signed URL with all authentication parameters:

```json
{
    "success": true,
    "fullUploadUrl": "http://192.168.50.168:8080/api/oss/upload?signature=xxx&timestamp=xxx&nonce=xxx&path=xxx",
    "innerName": "filename.pdf"
}
```

This meant we didn't need to reverse-engineer the signature algorithm - the server generates it for us!

### Step 3: Reverse Engineering Authentication

The login process was more complex and required JavaScript debugging.

#### Initial Observation

The login request sends a 64-character hex string as the password:

```json
{
    "account": "user@example.com",
    "password": "475187fd54cf6f9522e57c8574dfaeafbf6c422a716239c20191342effee419d",
    "timestamp": 1768372962915
}
```

#### Finding the Hashing Algorithm

**Attempt 1: Simple SHA256** - Failed
```javascript
CryptoJS.SHA256("password").toString()  // Didn't match
```

**Attempt 2: Using Console Hooks**

We hooked `JSON.stringify` to capture the exact moment the password was being sent:

```javascript
const originalStringify = JSON.stringify;
JSON.stringify = function(obj) {
    if (obj && obj.password) {
        console.log('Password being sent:', obj.password);
        console.trace('Called from:');
    }
    return originalStringify.apply(this, arguments);
};
```

This revealed the call stack, leading us to `login.vue:537`.

**Attempt 3: Setting Breakpoints**

We set a breakpoint on line 537 of the login component and discovered:

```javascript
var pd = SHA256(obj.password + resu.data.randomCode);
```

Inspecting `obj.password` in the debugger revealed it was already a **32-character hex string** - an MD5 hash!

```javascript
obj.password  // Returns: '81306a5b7226325082e5aede49c94b74'
```

#### The Complete Algorithm

The password hashing uses a **two-step process**:

1. **MD5** the plaintext password
2. **SHA256** the MD5 hash concatenated with a server-provided `randomCode`

```
Final Password = SHA256(MD5(plaintext_password) + randomCode)
```

#### The Login Flow

```
1. POST /api/official/user/query/random/code
   Request:  {"account": "user@example.com"}
   Response: {"randomCode": "mSAmm6HP", "timestamp": 1768375591512}

2. Hash the password:
   md5_hash = MD5("plaintext_password")  
   final_hash = SHA256(md5_hash + "mSAmm6HP")

3. POST /api/official/user/account/login/new
   Request:  {"account": "...", "password": final_hash, "timestamp": ...}
   Response: {"token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9..."}
```

### Step 4: Directory Listing

Initially, we assumed the endpoint was `/api/file/list`, but it returned 404. By clicking around the web interface and monitoring network requests, we found the correct endpoint:

```
POST /api/file/list/query
{
    "directoryId": "0",
    "pageNo": 1,
    "pageSize": 100,
    "order": "time",
    "sequence": "desc"
}
```

The response structure used `userFileVOList` instead of a simple `data` array, and folders were marked with `"isFolder": "Y"` (string) rather than a boolean.

## API Endpoints Summary

| Endpoint | Method | Purpose |
|----------|--------|---------|
| `/api/official/user/query/random/code` | POST | Get randomCode for login |
| `/api/official/user/account/login/new` | POST | Authenticate and get JWT |
| `/api/file/list/query` | POST | List directory contents |
| `/api/file/upload/apply` | POST | Request upload permission |
| `/api/oss/upload` | POST | Upload file (multipart) |
| `/api/file/upload/finish` | POST | Confirm upload complete |
| `/api/file/capacity/query` | POST | Check storage capacity |

## Authentication Details

### JWT Token Structure

The JWT token contains:
```json
{
    "createTime": 1768423117,
    "exp": 1771015117,
    "userId": "1150526881013252096",
    "key": "1150526881013252096_1768423117_1763418604164"
}
```

- Tokens expire in approximately **30 days**
- The `key` field contains: `{userId}_{createTime}_{secret}`

### Request Headers

Authenticated requests require:
```
x-access-token: {JWT token}
withCredentials: true
Content-Type: application/json
```

The `/api/file/upload/apply` endpoint additionally requires:
```
timestamp: {milliseconds since epoch}
nonce: {10 random digits}{timestamp}
```

## Debugging Techniques Used

### 1. Console Hooks

Intercepting functions to see inputs/outputs:

```javascript
// Hook JSON.stringify to see what's being sent
const orig = JSON.stringify;
JSON.stringify = function(obj) {
    if (obj?.password) console.trace('Password:', obj.password);
    return orig.apply(this, arguments);
};
```

### 2. XHR Breakpoints

In Chrome DevTools:
1. Sources tab → XHR/fetch Breakpoints
2. Add pattern like `login`
3. When request fires, inspect the Call Stack

### 3. Examining Minified Code

When source maps weren't available:
1. Use Cmd+P to open files by name
2. Search across all files with Cmd+Shift+F
3. Set breakpoints and inspect variables in the Scope panel

### 4. Comparing Multiple Samples

Capturing multiple requests with different parameters helped identify patterns:
- Which fields change vs stay constant
- Timestamp formats
- Nonce generation patterns

## Lessons Learned

1. **Don't assume simple hashing** - Always verify by debugging the actual code
2. **Check pre-processing** - Data may be transformed before reaching the obvious code path
3. **Use console hooks** - `console.trace()` is invaluable for finding code paths
4. **Compare multiple samples** - Patterns emerge when comparing different requests
5. **Server-side signing is common** - Many APIs generate signatures server-side, simplifying client implementation

---

## License

This project is provided as-is for educational and personal use. Use responsibly and in accordance with Supernote's terms of service.