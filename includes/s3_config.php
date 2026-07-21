<?php
/**
 * Amazon S3 configuration for media uploads.
 * 
 * - Local dev:  Loads AWS keys from includes/.env.php (gitignored)
 * - EC2:        Auto-detects IAM role credentials from instance metadata
 */

// Always require AWS SDK autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// Try to load local credentials file (gitignored, only exists on local dev)
$envPath = __DIR__ . '/.env.php';
if (file_exists($envPath)) {
    require_once $envPath;
}

// Determine region
$region = defined('AWS_REGION') ? AWS_REGION : 'us-east-1';

// Create S3 client
$s3Config = [
    'version' => 'latest',
    'region'  => $region,
    'suppress_php_deprecation_warning' => true,
];

// If local credentials exist, use them; otherwise use EC2 IAM role (auto-detected)
if (defined('AWS_KEY') && defined('AWS_SECRET') && defined('AWS_TOKEN')) {
    $s3Config['credentials'] = [
        'key'    => AWS_KEY,
        'secret' => AWS_SECRET,
        'token'  => AWS_TOKEN
    ];
}

$s3Client = new Aws\S3\S3Client($s3Config);

// Register S3 stream wrapper
$s3Client->registerStreamWrapper();

/**
 * Helper: resolve a media file_path to a full S3 public URL.
 * @param string $filePath  The value stored in event_media.file_path (S3 key like "uploads/filename.jpg")
 * @param bool   $isAdmin   Ignored in S3-only mode (all URLs are absolute)
 * @return string Full S3 URL
 */
function getMediaUrl(string $filePath, bool $isAdmin = false): string
{
    return S3_URL_BASE . $filePath;
}
?>