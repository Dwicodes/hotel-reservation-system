<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - HEADER INCLUDE
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Common header with HTML head section for all pages
 * ============================================================================
 */

// Set default page title if not set
if (!isset($page_title)) {
    $page_title = 'Hotel Reservation System';
}

// Set default meta description if not set
if (!isset($meta_description)) {
    $meta_description = 'Sistem Reservasi Hotel - Booking kamar hotel online dengan mudah dan aman';
}

// Set default meta keywords if not set
if (!isset($meta_keywords)) {
    $meta_keywords = 'hotel, reservasi, booking, kamar, online, travel, accommodation';
}

// Get current page name for active navigation
$current_page = basename($_SERVER['PHP_SELF'], '.php');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    
    <!-- Primary Meta Tags -->
    <title><?php echo htmlspecialchars($page_title); ?> - <?php echo defined('APP_NAME') ? APP_NAME : 'Hotel Reservation System'; ?></title>
    <meta name="title" content="<?php echo htmlspecialchars($page_title); ?> - <?php echo defined('APP_NAME') ? APP_NAME : 'Hotel Reservation System'; ?>">
    <meta name="description" content="<?php echo htmlspecialchars($meta_description); ?>">
    <meta name="keywords" content="<?php echo htmlspecialchars($meta_keywords); ?>">
    <meta name="author" content="Hotel Management Team">
    <meta name="robots" content="index, follow">
    <meta name="language" content="Indonesian">
    
    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']; ?>">
    <meta property="og:title" content="<?php echo htmlspecialchars($page_title); ?> - <?php echo defined('APP_NAME') ? APP_NAME : 'Hotel Reservation System'; ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($meta_description); ?>">
    <meta property="og:image" content="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/images/hotel-og-image.jpg">
    <meta property="og:site_name" content="<?php echo defined('APP_NAME') ? APP_NAME : 'Hotel Reservation System'; ?>">
    <meta property="og:locale" content="id_ID">
    
    <!-- Twitter -->
    <meta property="twitter:card" content="summary_large_image">
    <meta property="twitter:url" content="<?php echo (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']; ?>">
    <meta property="twitter:title" content="<?php echo htmlspecialchars($page_title); ?> - <?php echo defined('APP_NAME') ? APP_NAME : 'Hotel Reservation System'; ?>">
    <meta property="twitter:description" content="<?php echo htmlspecialchars($meta_description); ?>">
    <meta property="twitter:image" content="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/images/hotel-twitter-image.jpg">
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/images/favicon.ico">
    <link rel="icon" type="image/png" sizes="16x16" href="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/images/favicon-16x16.png">
    <link rel="icon" type="image/png" sizes="32x32" href="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/images/favicon-32x32.png">
    <link rel="apple-touch-icon" sizes="180x180" href="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/images/apple-touch-icon.png">
    <link rel="manifest" href="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/images/site.webmanifest">
    
    <!-- DNS Prefetch for better performance -->
    <link rel="dns-prefetch" href="//fonts.googleapis.com">
    <link rel="dns-prefetch" href="//cdn.jsdelivr.net">
    <link rel="dns-prefetch" href="//cdnjs.cloudflare.com">
    
    <!-- Preconnect for critical resources -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    
    <!-- CSS Libraries -->
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" 
          integrity="sha384-9ndCyUa4O+c+bPmOEt5iiTPfSX/m3KNiKuv6bNBq2kFhWr8F2VWJ5vEj5mK5y1/P" crossorigin="anonymous">
    
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" 
          integrity="sha512-iecdLmaskl7CVkqkXNQ/ZH/XLlvWZOJyj7Yy7tcenmpD1ypASozpmT/E0iPtmFIB46ZmdtAc9eNBvH0H/ZpiBw==" crossorigin="anonymous" referrerpolicy="no-referrer">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- AOS (Animate On Scroll) Library -->
    <link href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" rel="stylesheet">
    
    <!-- Swiper CSS for carousels -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@10/swiper-bundle.min.css">
    
    <!-- Flatpickr for date pickers -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    
    <!-- Custom CSS Files -->
    <link rel="stylesheet" href="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/css/responsive.css">
    <link rel="stylesheet" href="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/css/themes.css">
    
    <?php if (isset($additional_css) && is_array($additional_css)): ?>
        <?php foreach ($additional_css as $css_file): ?>
            <link rel="stylesheet" href="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/css/<?php echo htmlspecialchars($css_file); ?>">
        <?php endforeach; ?>
    <?php endif; ?>
    
    <!-- Inline CSS for critical styling -->
    <style>
        :root {
            --primary-color: #007bff;
            --secondary-color: #6c757d;
            --success-color: #28a745;
            --danger-color: #dc3545;
            --warning-color: #ffc107;
            --info-color: #17a2b8;
            --light-color: #f8f9fa;
            --dark-color: #343a40;
            --font-family-primary: 'Inter', sans-serif;
            --font-family-heading: 'Playfair Display', serif;
            --border-radius: 8px;
            --box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s ease;
        }
        
        * {
            box-sizing: border-box;
        }
        
        body {
            font-family: var(--font-family-primary);
            line-height: 1.6;
            color: var(--dark-color);
            background-color: var(--light-color);
            margin: 0;
            padding: 0;
            scroll-behavior: smooth;
        }
        
        h1, h2, h3, h4, h5, h6 {
            font-family: var(--font-family-heading);
            font-weight: 600;
            line-height: 1.2;
            margin-bottom: 1rem;
        }
        
        .btn {
            border-radius: var(--border-radius);
            font-weight: 500;
            text-transform: none;
            transition: var(--transition);
            box-shadow: var(--box-shadow);
        }
        
        .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);
        }
        
        .card {
            border: none;
            border-radius: calc(var(--border-radius) * 2);
            box-shadow: var(--box-shadow);
            transition: var(--transition);
        }
        
        .card:hover {
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }
        
        .form-control {
            border-radius: var(--border-radius);
            border: 2px solid #e9ecef;
            transition: var(--transition);
        }
        
        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
        }
        
        /* Loading animation */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        /* Utility classes */
        .text-primary { color: var(--primary-color) !important; }
        .text-secondary { color: var(--secondary-color) !important; }
        .text-success { color: var(--success-color) !important; }
        .text-danger { color: var(--danger-color) !important; }
        .text-warning { color: var(--warning-color) !important; }
        .text-info { color: var(--info-color) !important; }
        
        .bg-primary { background-color: var(--primary-color) !important; }
        .bg-secondary { background-color: var(--secondary-color) !important; }
        .bg-success { background-color: var(--success-color) !important; }
        .bg-danger { background-color: var(--danger-color) !important; }
        .bg-warning { background-color: var(--warning-color) !important; }
        .bg-info { background-color: var(--info-color) !important; }
        
        /* Responsive utilities */
        @media (max-width: 768px) {
            .container-fluid {
                padding-left: 15px;
                padding-right: 15px;
            }
            
            h1 { font-size: 1.75rem; }
            h2 { font-size: 1.5rem; }
            h3 { font-size: 1.25rem; }
        }
        
        /* Print styles */
        @media print {
            .no-print {
                display: none !important;
            }
            
            body {
                background: white !important;
                color: black !important;
            }
            
            .card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
            }
        }
        
        /* High contrast mode support */
        @media (prefers-contrast: high) {
            .card {
                border: 2px solid #000;
            }
            
            .btn {
                border: 2px solid;
            }
        }
        
        /* Reduced motion support */
        @media (prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
                scroll-behavior: auto !important;
            }
        }
    </style>
    
    <!-- Additional inline styles for specific pages -->
    <?php if (isset($inline_css)): ?>
        <style><?php echo $inline_css; ?></style>
    <?php endif; ?>
    
    <!-- Structured Data for SEO -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "Hotel",
        "name": "<?php echo defined('APP_NAME') ? APP_NAME : 'Hotel Reservation System'; ?>",
        "description": "<?php echo htmlspecialchars($meta_description); ?>",
        "url": "<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>",
        "logo": "<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/images/logo.png",
        "image": "<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/images/hotel-main.jpg",
        "priceRange": "$$",
        "address": {
            "@type": "PostalAddress",
            "streetAddress": "Jl. Hotel Indonesia No. 123",
            "addressLocality": "Jakarta",
            "addressRegion": "DKI Jakarta",
            "postalCode": "10310",
            "addressCountry": "ID"
        },
        "telephone": "+62-21-1234567",
        "email": "info@hotelreservation.com",
        "amenityFeature": [
            {
                "@type": "LocationFeatureSpecification",
                "name": "Free WiFi",
                "value": true
            },
            {
                "@type": "LocationFeatureSpecification", 
                "name": "Parking",
                "value": true
            },
            {
                "@type": "LocationFeatureSpecification",
                "name": "24-hour front desk",
                "value": true
            }
        ],
        "hasOfferCatalog": {
            "@type": "OfferCatalog",
            "name": "Hotel Room Booking",
            "itemListElement": [
                {
                    "@type": "Offer",
                    "itemOffered": {
                        "@type": "Hotel",
                        "name": "Hotel Room Reservation"
                    }
                }
            ]
        }
    }
    </script>
    
    <!-- Google Analytics (Replace with your tracking ID) -->
    <?php if (defined('GOOGLE_ANALYTICS_ID') && !empty(GOOGLE_ANALYTICS_ID)): ?>
    <!-- Google tag (gtag.js) -->
    <script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo GOOGLE_ANALYTICS_ID; ?>"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        gtag('config', '<?php echo GOOGLE_ANALYTICS_ID; ?>');
    </script>
    <?php endif; ?>
    
    <!-- Security Headers via Meta Tags -->
    <meta http-equiv="X-Content-Type-Options" content="nosniff">
    <meta http-equiv="X-Frame-Options" content="DENY">
    <meta http-equiv="X-XSS-Protection" content="1; mode=block">
    <meta http-equiv="Referrer-Policy" content="strict-origin-when-cross-origin">
    
    <!-- Theme Color for mobile browsers -->
    <meta name="theme-color" content="#007bff">
    <meta name="msapplication-TileColor" content="#007bff">
    <meta name="msapplication-config" content="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/images/browserconfig.xml">
    
    <!-- Preload critical resources -->
    <link rel="preload" href="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/css/style.css" as="style">
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" as="style">
    
    <!-- Additional head elements for specific pages -->
    <?php if (isset($additional_head_elements)): ?>
        <?php echo $additional_head_elements; ?>
    <?php endif; ?>
</head>
<body class="<?php echo isset($body_class) ? htmlspecialchars($body_class) : ''; ?>" 
      data-page="<?php echo htmlspecialchars($current_page); ?>"
      <?php echo isset($body_attributes) ? $body_attributes : ''; ?>>
    
    <!-- Skip to main content for accessibility -->
    <a href="#main-content" class="visually-hidden-focusable btn btn-primary position-absolute" style="top: 10px; left: 10px; z-index: 9999;">
        Skip to main content
    </a>
    
    <!-- Page loading indicator -->
    <div id="page-loader" class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center bg-white" style="z-index: 9999;">
        <div class="text-center">
            <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-3 text-muted">Loading...</p>
        </div>
    </div>
    
    <!-- JavaScript to hide loader -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const loader = document.getElementById('page-loader');
            if (loader) {
                setTimeout(function() {
                    loader.style.opacity = '0';
                    loader.style.transition = 'opacity 0.5s ease';
                    setTimeout(function() {
                        loader.style.display = 'none';
                    }, 500);
                }, 100);
            }
        });
    </script>
