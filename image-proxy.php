<?php
/**
 * Simple Image Proxy for Room Images
 * Downloads and caches external images locally
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Get the image URL from query parameter
$image_url = $_GET['url'] ?? '';

if (empty($image_url)) {
    // Return a default gradient image
    header('Content-Type: image/svg+xml');
    echo generateGradientSVG('#d4af37', '#f4d03f', 'No Image');
    exit;
}

// Create cache directory
$cache_dir = 'assets/cache/images/';
if (!file_exists($cache_dir)) {
    mkdir($cache_dir, 0755, true);
}

// Generate cache filename based on URL
$cache_filename = $cache_dir . md5($image_url) . '.jpg';

// Check if cached version exists and is less than 24 hours old
if (file_exists($cache_filename) && (time() - filemtime($cache_filename)) < 86400) {
    // Serve cached image
    header('Content-Type: image/jpeg');
    header('Cache-Control: public, max-age=86400');
    readfile($cache_filename);
    exit;
}

// Try to download the image
$image_data = @file_get_contents($image_url);

if ($image_data === false) {
    // Failed to download, return gradient SVG
    header('Content-Type: image/svg+xml');
    echo generateGradientSVG('#e74c3c', '#c0392b', 'Image Not Available');
    exit;
}

// Save to cache
file_put_contents($cache_filename, $image_data);

// Serve the image
header('Content-Type: image/jpeg');
header('Cache-Control: public, max-age=86400');
echo $image_data;

function generateGradientSVG($color1, $color2, $text) {
    return '<?xml version="1.0" encoding="UTF-8"?>
    <svg width="800" height="600" xmlns="http://www.w3.org/2000/svg">
        <defs>
            <linearGradient id="grad" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" style="stop-color:' . $color1 . ';stop-opacity:1" />
                <stop offset="100%" style="stop-color:' . $color2 . ';stop-opacity:1" />
            </linearGradient>
        </defs>
        <rect width="100%" height="100%" fill="url(#grad)" />
        <text x="50%" y="45%" text-anchor="middle" fill="white" font-family="Arial, sans-serif" font-size="24" font-weight="bold">
            <tspan x="50%" dy="0">🏨</tspan>
            <tspan x="50%" dy="40">' . htmlspecialchars($text) . '</tspan>
        </text>
    </svg>';
}
?>
