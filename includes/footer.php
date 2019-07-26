<?php
/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - FOOTER INCLUDE
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Common footer for all pages
 * ============================================================================
 */

// Get current year for copyright
$current_year = date('Y');

// Get app name from config or use default
$app_name = defined('APP_NAME') ? APP_NAME : 'Hotel Reservation System';
?>

    <!-- Footer -->
    <footer class="site-footer mt-auto">
        <div class="container-fluid">
            <div class="footer-content">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <div class="footer-info">
                            <h5 class="footer-title">
                                <i class="fas fa-hotel me-2"></i>
                                <?php echo htmlspecialchars($app_name); ?>
                            </h5>
                            <p class="footer-description mb-0">
                                Sistem manajemen hotel yang mudah dan aman untuk kebutuhan reservasi Anda.
                            </p>
                        </div>
                    </div>
                    <div class="col-md-6 text-md-end">
                        <div class="footer-links">
                            <a href="#" class="footer-link">
                                <i class="fas fa-phone me-1"></i>
                                Kontak
                            </a>
                            <a href="#" class="footer-link">
                                <i class="fas fa-info-circle me-1"></i>
                                Tentang
                            </a>
                            <a href="#" class="footer-link">
                                <i class="fas fa-shield-alt me-1"></i>
                                Privasi
                            </a>
                        </div>
                    </div>
                </div>
                
                <hr class="footer-divider">
                
                <div class="row align-items-center">
                    <div class="col-12">
                        <div class="copyright">
                            <p class="mb-0">
                                &copy; 2019 
                                <strong><?php echo htmlspecialchars($app_name); ?></strong>. 
                                All rights reserved. 
                                <span class="text-muted">|</span>
                                Developed with <i class="fas fa-heart text-danger"></i> for dwi rahman.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Back to Top Button -->
        <button type="button" class="btn-back-to-top" id="backToTop" title="Kembali ke atas">
            <i class="fas fa-chevron-up"></i>
        </button>
    </footer>

    <!-- JavaScript Libraries -->
    <!-- Bootstrap JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" 
            integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script>
    
    <!-- AOS (Animate On Scroll) Library -->
    <script src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
    
    <!-- Swiper JS for carousels -->
    <script src="https://cdn.jsdelivr.net/npm/swiper@10/swiper-bundle.min.js"></script>
    
    <!-- Flatpickr for date pickers -->
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    
    <!-- Custom JavaScript -->
    <script src="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/js/main.js"></script>
    
    <?php if (isset($additional_js) && is_array($additional_js)): ?>
        <?php foreach ($additional_js as $js_file): ?>
            <script src="<?php echo defined('BASE_URL') ? BASE_URL : ''; ?>/assets/js/<?php echo htmlspecialchars($js_file); ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>
    
    <!-- Inline JavaScript for footer functionality -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize AOS if available
            if (typeof AOS !== 'undefined') {
                AOS.init({
                    duration: 800,
                    easing: 'ease-in-out',
                    once: true,
                    offset: 50
                });
            }
            
            // Back to top button functionality
            const backToTopBtn = document.getElementById('backToTop');
            
            if (backToTopBtn) {
                // Show/hide back to top button based on scroll position
                window.addEventListener('scroll', function() {
                    if (window.pageYOffset > 300) {
                        backToTopBtn.classList.add('show');
                    } else {
                        backToTopBtn.classList.remove('show');
                    }
                });
                
                // Smooth scroll to top when clicked
                backToTopBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    window.scrollTo({
                        top: 0,
                        behavior: 'smooth'
                    });
                });
            }
            
            // Auto-hide alerts after 5 seconds
            const alerts = document.querySelectorAll('.alert[data-auto-dismiss]');
            alerts.forEach(function(alert) {
                setTimeout(function() {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                }, 5000);
            });
            
            // Initialize tooltips
            const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            tooltipTriggerList.map(function(tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
            
            // Initialize popovers
            const popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
            popoverTriggerList.map(function(popoverTriggerEl) {
                return new bootstrap.Popover(popoverTriggerEl);
            });
            
            // Form validation enhancement
            const forms = document.querySelectorAll('.needs-validation');
            Array.prototype.slice.call(forms).forEach(function(form) {
                form.addEventListener('submit', function(event) {
                    if (!form.checkValidity()) {
                        event.preventDefault();
                        event.stopPropagation();
                    }
                    form.classList.add('was-validated');
                }, false);
            });
            
            // Add loading state to buttons with data-loading attribute
            const loadingBtns = document.querySelectorAll('[data-loading]');
            loadingBtns.forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const originalText = this.innerHTML;
                    const loadingText = this.dataset.loading || 'Loading...';
                    
                    this.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status"></span>${loadingText}`;
                    this.disabled = true;
                    
                    // Re-enable after 5 seconds (fallback)
                    setTimeout(() => {
                        this.innerHTML = originalText;
                        this.disabled = false;
                    }, 5000);
                });
            });
            
            // Print functionality
            const printBtns = document.querySelectorAll('[data-print]');
            printBtns.forEach(function(btn) {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    window.print();
                });
            });
            
            // Console log for debugging (remove in production)
            console.log('<?php echo $app_name; ?> - Footer loaded successfully');
            console.log('Current page:', document.body.dataset.page || 'unknown');
        });
        
        // Global utility functions
        window.HotelSystem = {
            // Show notification
            showNotification: function(message, type = 'info') {
                const alertDiv = document.createElement('div');
                alertDiv.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
                alertDiv.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
                alertDiv.innerHTML = `
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                `;
                
                document.body.appendChild(alertDiv);
                
                // Auto remove after 5 seconds
                setTimeout(() => {
                    if (alertDiv.parentNode) {
                        alertDiv.parentNode.removeChild(alertDiv);
                    }
                }, 5000);
            },
            
            // Format currency
            formatCurrency: function(amount) {
                return new Intl.NumberFormat('id-ID', {
                    style: 'currency',
                    currency: 'IDR',
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 0
                }).format(amount);
            },
            
            // Format date
            formatDate: function(dateString, options = {}) {
                const defaultOptions = {
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric'
                };
                return new Date(dateString).toLocaleDateString('id-ID', {...defaultOptions, ...options});
            },
            
            // Confirm action
            confirm: function(message, callback) {
                if (window.confirm(message)) {
                    callback();
                }
            }
        };
    </script>
    
    <!-- Additional inline JavaScript for specific pages -->
    <?php if (isset($inline_js)): ?>
        <script><?php echo $inline_js; ?></script>
    <?php endif; ?>

    <!-- Footer Styles -->
    <style>
        .site-footer {
            background: linear-gradient(135deg, #2c3e50 0%, #3498db 100%);
            color: white;
            padding: 2rem 0 1rem;
            margin-top: 3rem;
            position: relative;
            overflow: hidden;
        }
        
        .site-footer::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 20"><defs><pattern id="grain" width="100" height="100" patternUnits="userSpaceOnUse"><circle cx="20" cy="20" r="1" fill="%23ffffff" opacity="0.05"/><circle cx="80" cy="80" r="1" fill="%23ffffff" opacity="0.05"/></pattern></defs><rect width="100%" height="100%" fill="url(%23grain)"/></svg>');
            opacity: 0.3;
        }
        
        .footer-content {
            position: relative;
            z-index: 1;
        }
        
        .footer-title {
            color: white;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        
        .footer-description {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.9rem;
            line-height: 1.5;
        }
        
        .footer-links {
            margin-bottom: 1rem;
        }
        
        .footer-link {
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            font-size: 0.9rem;
            margin-left: 1rem;
            transition: all 0.3s ease;
        }
        
        .footer-link:hover {
            color: white;
            text-decoration: none;
            transform: translateY(-1px);
        }
        
        .footer-divider {
            border-color: rgba(255, 255, 255, 0.2);
            margin: 1.5rem 0;
        }
        
        .copyright {
            color: rgba(255, 255, 255, 0.9);
            font-size: 0.9rem;
        }
        
        .footer-version {
            color: rgba(255, 255, 255, 0.6);
            font-size: 0.8rem;
        }
        
        .btn-back-to-top {
            position: fixed;
            bottom: 20px;
            right: 20px;
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
            color: white;
            border: none;
            border-radius: 50%;
            box-shadow: 0 4px 15px rgba(0, 123, 255, 0.3);
            cursor: pointer;
            opacity: 0;
            visibility: hidden;
            transform: translateY(20px);
            transition: all 0.3s ease;
            z-index: 1000;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }
        
        .btn-back-to-top.show {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }
        
        .btn-back-to-top:hover {
            background: linear-gradient(135deg, #0056b3 0%, #004085 100%);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 123, 255, 0.4);
        }
        
        .btn-back-to-top:focus {
            outline: 2px solid #fff;
            outline-offset: 2px;
        }
        
        /* Responsive adjustments */
        @media (max-width: 768px) {
            .site-footer {
                padding: 1.5rem 0 1rem;
                text-align: center;
            }
            
            .footer-links {
                margin-top: 1rem;
            }
            
            .footer-link {
                margin: 0 0.5rem;
                display: inline-block;
                margin-bottom: 0.5rem;
            }
            
            .btn-back-to-top {
                bottom: 15px;
                right: 15px;
                width: 45px;
                height: 45px;
                font-size: 1.1rem;
            }
        }
        
        /* Print styles */
        @media print {
            .site-footer,
            .btn-back-to-top {
                display: none !important;
            }
        }
        
        /* High contrast mode */
        @media (prefers-contrast: high) {
            .site-footer {
                background: #000;
                border-top: 2px solid #fff;
            }
            
            .footer-divider {
                border-color: #fff;
            }
        }
        
        /* Reduced motion */
        @media (prefers-reduced-motion: reduce) {
            .btn-back-to-top,
            .footer-link {
                transition: none;
            }
        }
    </style>

</body>
</html>
