/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - GUEST JAVASCRIPT
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: JavaScript functions for guest panel operations
 * Dependencies: None (Pure JavaScript)
 * ============================================================================
 */

'use strict';

/**
 * ==========================================================================
 * GLOBAL VARIABLES & CONFIGURATION
 * ==========================================================================
 */
const GuestSystem = {
    // API endpoints
    endpoints: {
        rooms: 'api/rooms.php',
        bookings: 'api/bookings.php',
        availability: 'api/availability.php',
        pricing: 'api/pricing.php',
        gallery: 'api/gallery.php'
    },
    
    // Current data state
    currentData: {
        selectedRoom: null,
        roomGallery: [],
        bookingDetails: {},
        pricingBreakdown: {}
    },
    
    // Form validation rules
    validationRules: {
        required: ['first_name', 'last_name', 'email', 'phone', 'checkin_date', 'checkout_date', 'room_id'],
        email: ['email'],
        phone: ['phone'],
        date: ['checkin_date', 'checkout_date'],
        minLength: {
            'first_name': 2,
            'last_name': 2,
            'phone': 10
        }
    },
    
    // Gallery settings
    gallery: {
        currentIndex: 0,
        isFullscreen: false,
        autoSlideInterval: null
    }
};

/**
 * ==========================================================================
 * INITIALIZATION - SETUP DOM AFTER PAGE LOAD
 * ==========================================================================
 */
document.addEventListener('DOMContentLoaded', function() {
    console.log('🔧 Guest System JavaScript initialized');
    
    // Initialize all guest functions
    initializeEventListeners();
    initializeFormValidation();
    initializeRoomPreview();
    initializePricingCalculator();
    initializeBookingFlow();
    loadInitialData();
    
    console.log('✅ Guest panel ready');
});

/**
 * Initialize all event listeners for guest panel
 */
function initializeEventListeners() {
    // Room selection and preview
    const roomCards = document.querySelectorAll('.room-card');
    roomCards.forEach(card => {
        card.addEventListener('click', handleRoomSelection);
    });
    
    // Room gallery triggers
    const galleryTriggers = document.querySelectorAll('.room-gallery-trigger');
    galleryTriggers.forEach(trigger => {
        trigger.addEventListener('click', openRoomGallery);
    });
    
    // Date inputs for pricing calculation
    const dateInputs = document.querySelectorAll('.booking-date');
    dateInputs.forEach(input => {
        input.addEventListener('change', calculateBookingCost);
    });
    
    // Guest count inputs
    const guestInputs = document.querySelectorAll('.guest-count');
    guestInputs.forEach(input => {
        input.addEventListener('change', calculateBookingCost);
    });
    
    // Special requests toggle
    const specialRequestsToggle = document.querySelector('#special-requests-toggle');
    if (specialRequestsToggle) {
        specialRequestsToggle.addEventListener('change', toggleSpecialRequests);
    }
    
    // Booking form submission
    const bookingForms = document.querySelectorAll('.booking-form');
    bookingForms.forEach(form => {
        form.addEventListener('submit', handleBookingSubmission);
    });
    
    // Cancellation buttons
    const cancelButtons = document.querySelectorAll('.cancel-booking-btn');
    cancelButtons.forEach(button => {
        button.addEventListener('click', handleBookingCancellation);
    });
    
    // Room filter controls
    const filterControls = document.querySelectorAll('.room-filter');
    filterControls.forEach(control => {
        control.addEventListener('change', filterRooms);
    });
    
    // Search functionality
    const searchInput = document.querySelector('.room-search');
    if (searchInput) {
        searchInput.addEventListener('input', debounce(searchRooms, 300));
    }
    
    // Promo code input
    const promoInput = document.querySelector('.promo-code-input');
    if (promoInput) {
        promoInput.addEventListener('blur', validatePromoCode);
    }
    
    // Terms and conditions checkbox
    const termsCheckbox = document.querySelector('#terms-conditions');
    if (termsCheckbox) {
        termsCheckbox.addEventListener('change', validateTermsAcceptance);
    }
}

/**
 * ==========================================================================
 * ROOM PREVIEW & GALLERY FUNCTIONALITY
 * ==========================================================================
 */

/**
 * Initialize room preview functionality
 */
function initializeRoomPreview() {
    // Create gallery modal if not exists
    createGalleryModal();
    
    // Initialize image lazy loading
    initializeLazyLoading();
    
    // Initialize room comparison
    initializeRoomComparison();
}

/**
 * Create gallery modal structure
 */
function createGalleryModal() {
    if (document.querySelector('#roomGalleryModal')) return;
    
    const modalHTML = `
        <div class="modal fade" id="roomGalleryModal" tabindex="-1">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Galeri Kamar</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-0">
                        <div class="gallery-container">
                            <div class="gallery-main-image">
                                <img id="galleryMainImage" class="img-fluid w-100" alt="Room Image">
                                <div class="gallery-controls">
                                    <button class="btn btn-light gallery-prev" onclick="previousImage()">
                                        <i class="fas fa-chevron-left"></i>
                                    </button>
                                    <button class="btn btn-light gallery-next" onclick="nextImage()">
                                        <i class="fas fa-chevron-right"></i>
                                    </button>
                                    <button class="btn btn-light gallery-fullscreen" onclick="toggleFullscreen()">
                                        <i class="fas fa-expand"></i>
                                    </button>
                                </div>
                                <div class="gallery-counter">
                                    <span id="galleryCounter">1 / 1</span>
                                </div>
                            </div>
                            <div class="gallery-thumbnails" id="galleryThumbnails">
                                <!-- Thumbnails will be loaded here -->
                            </div>
                            <div class="gallery-info">
                                <h6 id="galleryRoomTitle">Room Title</h6>
                                <p id="galleryRoomDescription">Room description</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    document.body.insertAdjacentHTML('beforeend', modalHTML);
    
    // Add keyboard navigation
    document.addEventListener('keydown', handleGalleryKeyboard);
}

/**
 * Handle room selection and show preview
 */
function handleRoomSelection(event) {
    const roomCard = event.target.closest('.room-card');
    const roomId = parseInt(roomCard.dataset.roomId);
    
    if (!roomId) return;
    
    // Update selected room state
    updateRoomSelection(roomCard, roomId);
    
    // Load room details and gallery
    loadRoomDetails(roomId);
    
    // Update booking form
    updateBookingForm(roomId);
    
    // Calculate initial pricing
    calculateBookingCost();
}

/**
 * Update visual room selection
 */
function updateRoomSelection(selectedCard, roomId) {
    // Remove previous selection
    document.querySelectorAll('.room-card').forEach(card => {
        card.classList.remove('selected', 'border-primary');
    });
    
    // Add selection to current card
    selectedCard.classList.add('selected', 'border-primary');
    
    // Store selected room
    GuestSystem.currentData.selectedRoom = roomId;
    
    // Update room selection indicator
    const selectionBadge = selectedCard.querySelector('.selection-badge');
    if (!selectionBadge) {
        const badge = document.createElement('div');
        badge.className = 'selection-badge position-absolute top-0 end-0 bg-primary text-white p-2';
        badge.innerHTML = '<i class="fas fa-check"></i>';
        selectedCard.style.position = 'relative';
        selectedCard.appendChild(badge);
    }
}

/**
 * Load room details and gallery
 */
async function loadRoomDetails(roomId) {
    try {
        showRoomDetailsLoading();
        
        const response = await fetch(`${GuestSystem.endpoints.rooms}?action=details&id=${roomId}`);
        const result = await response.json();
        
        if (result.success && result.data) {
            displayRoomDetails(result.data);
            
            // Load room gallery
            await loadRoomGallery(roomId);
        } else {
            showNotification('Gagal memuat detail kamar', 'error');
        }
    } catch (error) {
        console.error('Error loading room details:', error);
        showNotification('Terjadi kesalahan saat memuat detail kamar', 'error');
    }
}

/**
 * Load room gallery images
 */
async function loadRoomGallery(roomId) {
    try {
        const response = await fetch(`${GuestSystem.endpoints.gallery}?action=room&id=${roomId}`);
        const result = await response.json();
        
        if (result.success && result.data) {
            GuestSystem.currentData.roomGallery = result.data;
            displayRoomGalleryPreview(result.data);
        }
    } catch (error) {
        console.error('Error loading room gallery:', error);
    }
}

/**
 * Display room details
 */
function displayRoomDetails(roomData) {
    const detailsContainer = document.querySelector('.room-details-container');
    if (!detailsContainer) return;
    
    detailsContainer.innerHTML = `
        <div class="card h-100">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">
                    <i class="fas fa-bed me-2"></i>
                    ${roomData.room_type} - Kamar ${roomData.room_number}
                </h5>
            </div>
            <div class="card-body">
                <div class="row mb-3">
                    <div class="col-md-6">
                        <p class="mb-2"><strong>Kapasitas:</strong> ${roomData.capacity} orang</p>
                        <p class="mb-2"><strong>Ukuran:</strong> ${roomData.size || '25'} m²</p>
                        <p class="mb-2"><strong>Lantai:</strong> ${roomData.floor || 'Lantai 2'}</p>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-2"><strong>Harga per Malam:</strong></p>
                        <h4 class="text-primary">${formatCurrency(roomData.price)}</h4>
                    </div>
                </div>
                
                <div class="mb-3">
                    <h6>Fasilitas Kamar:</h6>
                    <div class="amenities-list">
                        ${generateAmenitiesList(roomData.amenities)}
                    </div>
                </div>
                
                <div class="mb-3">
                    <h6>Deskripsi:</h6>
                    <p class="text-muted">${roomData.description || 'Kamar nyaman dengan fasilitas lengkap untuk kenyamanan Anda.'}</p>
                </div>
                
                <div class="room-gallery-preview">
                    <h6>Galeri Foto:</h6>
                    <div class="gallery-preview-container" id="roomGalleryPreview">
                        <div class="text-center text-muted">
                            <i class="fas fa-spinner fa-spin"></i> Memuat galeri...
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    detailsContainer.classList.remove('d-none');
}

/**
 * Generate amenities list HTML
 */
function generateAmenitiesList(amenities) {
    const defaultAmenities = [
        { icon: 'fas fa-wifi', name: 'WiFi Gratis' },
        { icon: 'fas fa-tv', name: 'TV LED' },
        { icon: 'fas fa-snowflake', name: 'AC' },
        { icon: 'fas fa-bath', name: 'Kamar Mandi Pribadi' },
        { icon: 'fas fa-bed', name: 'Tempat Tidur Nyaman' },
        { icon: 'fas fa-coffee', name: 'Mini Bar' }
    ];
    
    const amenitiesList = amenities ? JSON.parse(amenities) : defaultAmenities;
    
    return amenitiesList.map(amenity => `
        <div class="amenity-item d-inline-block me-3 mb-2">
            <i class="${amenity.icon} me-1 text-primary"></i>
            <small>${amenity.name}</small>
        </div>
    `).join('');
}

/**
 * Display room gallery preview
 */
function displayRoomGalleryPreview(galleryData) {
    const previewContainer = document.querySelector('#roomGalleryPreview');
    if (!previewContainer || !galleryData.length) return;
    
    const previewHTML = `
        <div class="row g-2">
            ${galleryData.slice(0, 4).map((image, index) => `
                <div class="col-3">
                    <div class="gallery-preview-item position-relative" 
                         onclick="openRoomGallery(${index})"
                         style="cursor: pointer;">
                        <img src="${image.thumbnail || image.url}" 
                             class="img-fluid rounded" 
                             alt="Room Image ${index + 1}">
                        ${index === 3 && galleryData.length > 4 ? `
                            <div class="gallery-overlay position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center bg-dark bg-opacity-50 rounded text-white">
                                <span class="fw-bold">+${galleryData.length - 4} foto</span>
                            </div>
                        ` : ''}
                    </div>
                </div>
            `).join('')}
        </div>
        <div class="mt-2">
            <button class="btn btn-outline-primary btn-sm" onclick="openRoomGallery(0)">
                <i class="fas fa-images me-1"></i>
                Lihat Semua Foto (${galleryData.length})
            </button>
        </div>
    `;
    
    previewContainer.innerHTML = previewHTML;
}

/**
 * Open room gallery modal
 */
function openRoomGallery(startIndex = 0) {
    const galleryData = GuestSystem.currentData.roomGallery;
    if (!galleryData.length) {
        showNotification('Tidak ada foto tersedia', 'info');
        return;
    }
    
    // Set current index
    GuestSystem.gallery.currentIndex = startIndex;
    
    // Load gallery content
    loadGalleryContent();
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById('roomGalleryModal'));
    modal.show();
    
    // Start auto-slide if enabled
    startAutoSlide();
}

/**
 * Load gallery content
 */
function loadGalleryContent() {
    const galleryData = GuestSystem.currentData.roomGallery;
    const currentIndex = GuestSystem.gallery.currentIndex;
    const currentImage = galleryData[currentIndex];
    
    // Update main image
    const mainImage = document.getElementById('galleryMainImage');
    mainImage.src = currentImage.url;
    mainImage.alt = currentImage.caption || `Room Image ${currentIndex + 1}`;
    
    // Update counter
    document.getElementById('galleryCounter').textContent = `${currentIndex + 1} / ${galleryData.length}`;
    
    // Update thumbnails
    loadGalleryThumbnails();
    
    // Update info
    const roomData = GuestSystem.currentData.selectedRoom;
    document.getElementById('galleryRoomTitle').textContent = currentImage.title || `Kamar ${roomData}`;
    document.getElementById('galleryRoomDescription').textContent = currentImage.caption || currentImage.description || '';
}

/**
 * Load gallery thumbnails
 */
function loadGalleryThumbnails() {
    const galleryData = GuestSystem.currentData.roomGallery;
    const currentIndex = GuestSystem.gallery.currentIndex;
    const thumbnailsContainer = document.getElementById('galleryThumbnails');
    
    const thumbnailsHTML = galleryData.map((image, index) => `
        <div class="gallery-thumbnail ${index === currentIndex ? 'active' : ''}" 
             onclick="goToImage(${index})">
            <img src="${image.thumbnail || image.url}" 
                 class="img-fluid" 
                 alt="Thumbnail ${index + 1}">
        </div>
    `).join('');
    
    thumbnailsContainer.innerHTML = thumbnailsHTML;
}

/**
 * Navigate to specific image
 */
function goToImage(index) {
    const galleryData = GuestSystem.currentData.roomGallery;
    if (index < 0 || index >= galleryData.length) return;
    
    GuestSystem.gallery.currentIndex = index;
    loadGalleryContent();
}

/**
 * Navigate to previous image
 */
function previousImage() {
    const galleryData = GuestSystem.currentData.roomGallery;
    const newIndex = GuestSystem.gallery.currentIndex - 1;
    goToImage(newIndex < 0 ? galleryData.length - 1 : newIndex);
}

/**
 * Navigate to next image
 */
function nextImage() {
    const galleryData = GuestSystem.currentData.roomGallery;
    const newIndex = GuestSystem.gallery.currentIndex + 1;
    goToImage(newIndex >= galleryData.length ? 0 : newIndex);
}

/**
 * Handle gallery keyboard navigation
 */
function handleGalleryKeyboard(event) {
    const modal = document.getElementById('roomGalleryModal');
    if (!modal.classList.contains('show')) return;
    
    switch (event.key) {
        case 'ArrowLeft':
            event.preventDefault();
            previousImage();
            break;
        case 'ArrowRight':
            event.preventDefault();
            nextImage();
            break;
        case 'Escape':
            event.preventDefault();
            bootstrap.Modal.getInstance(modal).hide();
            break;
    }
}

/**
 * ==========================================================================
 * PRICING CALCULATOR
 * ==========================================================================
 */

/**
 * Initialize pricing calculator
 */
function initializePricingCalculator() {
    // Set default dates
    setDefaultBookingDates();
    
    // Initialize price breakdown display
    createPriceBreakdownContainer();
}

/**
 * Calculate booking cost with all factors
 */
async function calculateBookingCost() {
    const checkinDate = document.querySelector('[name="checkin_date"]')?.value;
    const checkoutDate = document.querySelector('[name="checkout_date"]')?.value;
    const roomId = GuestSystem.currentData.selectedRoom;
    const adultGuests = parseInt(document.querySelector('[name="adult_guests"]')?.value || 1);
    const childGuests = parseInt(document.querySelector('[name="child_guests"]')?.value || 0);
    
    // Validate inputs
    if (!checkinDate || !checkoutDate || !roomId) {
        clearPriceBreakdown();
        return;
    }
    
    const checkin = new Date(checkinDate);
    const checkout = new Date(checkoutDate);
    
    // Validate dates
    if (checkout <= checkin) {
        showFieldError(document.querySelector('[name="checkout_date"]'), 'Tanggal check-out harus setelah check-in');
        clearPriceBreakdown();
        return;
    }
    
    if (checkin < new Date().setHours(0, 0, 0, 0)) {
        showFieldError(document.querySelector('[name="checkin_date"]'), 'Tanggal check-in tidak boleh di masa lalu');
        clearPriceBreakdown();
        return;
    }
    
    // Calculate duration
    const nights = Math.ceil((checkout - checkin) / (1000 * 60 * 60 * 24));
    
    if (nights > 30) {
        showFieldError(document.querySelector('[name="checkout_date"]'), 'Maksimal 30 malam per reservasi');
        return;
    }
    
    try {
        showPricingLoading();
        
        // Get pricing calculation from server
        const response = await fetch(`${GuestSystem.endpoints.pricing}?action=calculate`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                room_id: roomId,
                checkin_date: checkinDate,
                checkout_date: checkoutDate,
                adult_guests: adultGuests,
                child_guests: childGuests,
                promo_code: document.querySelector('[name="promo_code"]')?.value || null
            })
        });
        
        const result = await response.json();
        
        if (result.success) {
            displayPriceBreakdown(result.data);
            updateBookingTotal(result.data.total);
        } else {
            showNotification(result.message || 'Gagal menghitung harga', 'error');
            clearPriceBreakdown();
        }
    } catch (error) {
        console.error('Error calculating price:', error);
        showNotification('Terjadi kesalahan saat menghitung harga', 'error');
        clearPriceBreakdown();
    }
}

/**
 * Display detailed price breakdown
 */
function displayPriceBreakdown(pricingData) {
    const breakdownContainer = document.querySelector('.price-breakdown-container');
    if (!breakdownContainer) return;
    
    const {
        base_price,
        nights,
        subtotal,
        weekend_surcharge,
        extra_guest_fee,
        tax_amount,
        service_charge,
        discount_amount,
        promo_discount,
        total
    } = pricingData;
    
    let breakdownHTML = `
        <div class="card border-primary">
            <div class="card-header bg-primary text-white">
                <h6 class="mb-0">
                    <i class="fas fa-calculator me-2"></i>
                    Rincian Biaya
                </h6>
            </div>
            <div class="card-body">
                <div class="price-breakdown-item d-flex justify-content-between mb-2">
                    <span>Harga per malam:</span>
                    <span>${formatCurrency(base_price)}</span>
                </div>
                <div class="price-breakdown-item d-flex justify-content-between mb-2">
                    <span>Jumlah malam:</span>
                    <span>${nights} malam</span>
                </div>
                <div class="price-breakdown-item d-flex justify-content-between mb-2 pb-2 border-bottom">
                    <span>Subtotal:</span>
                    <span>${formatCurrency(subtotal)}</span>
                </div>
    `;
    
    // Additional charges
    if (weekend_surcharge > 0) {
        breakdownHTML += `
            <div class="price-breakdown-item d-flex justify-content-between mb-2 text-warning">
                <span><i class="fas fa-calendar-week me-1"></i>Weekend surcharge:</span>
                <span>+ ${formatCurrency(weekend_surcharge)}</span>
            </div>
        `;
    }
    
    if (extra_guest_fee > 0) {
        breakdownHTML += `
            <div class="price-breakdown-item d-flex justify-content-between mb-2 text-warning">
                <span><i class="fas fa-user-plus me-1"></i>Biaya tamu tambahan:</span>
                <span>+ ${formatCurrency(extra_guest_fee)}</span>
            </div>
        `;
    }
    
    if (service_charge > 0) {
        breakdownHTML += `
            <div class="price-breakdown-item d-flex justify-content-between mb-2">
                <span>Service charge (${pricingData.service_percent}%):</span>
                <span>+ ${formatCurrency(service_charge)}</span>
            </div>
        `;
    }
    
    if (tax_amount > 0) {
        breakdownHTML += `
            <div class="price-breakdown-item d-flex justify-content-between mb-2">
                <span>Pajak (${pricingData.tax_percent}%):</span>
                <span>+ ${formatCurrency(tax_amount)}</span>
            </div>
        `;
    }
    
    // Discounts
    if (discount_amount > 0) {
        breakdownHTML += `
            <div class="price-breakdown-item d-flex justify-content-between mb-2 text-success">
                <span><i class="fas fa-percentage me-1"></i>Diskon long stay:</span>
                <span>- ${formatCurrency(discount_amount)}</span>
            </div>
        `;
    }
    
    if (promo_discount > 0) {
        breakdownHTML += `
            <div class="price-breakdown-item d-flex justify-content-between mb-2 text-success">
                <span><i class="fas fa-tags me-1"></i>Diskon promo:</span>
                <span>- ${formatCurrency(promo_discount)}</span>
            </div>
        `;
    }
    
    breakdownHTML += `
                <div class="price-breakdown-item d-flex justify-content-between mt-3 pt-2 border-top">
                    <h6 class="mb-0">Total Pembayaran:</h6>
                    <h5 class="mb-0 text-primary">${formatCurrency(total)}</h5>
                </div>
            </div>
        </div>
        
        <div class="mt-3 text-center">
            <small class="text-muted">
                <i class="fas fa-info-circle me-1"></i>
                Harga sudah termasuk pajak dan biaya layanan
            </small>
        </div>
    `;
    
    breakdownContainer.innerHTML = breakdownHTML;
    breakdownContainer.classList.remove('d-none');
    
    // Store pricing data
    GuestSystem.currentData.pricingBreakdown = pricingData;
}

/**
 * Update booking total in form
 */
function updateBookingTotal(total) {
    const totalFields = document.querySelectorAll('[name="total_amount"]');
    totalFields.forEach(field => {
        field.value = total;
    });
    
    // Update any total display elements
    const totalDisplays = document.querySelectorAll('.booking-total-display');
    totalDisplays.forEach(display => {
        display.textContent = formatCurrency(total);
    });
}

/**
 * ==========================================================================
 * BOOKING FORM HANDLING
 * ==========================================================================
 */

/**
 * Initialize booking flow
 */
function initializeBookingFlow() {
    // Initialize form steps if exists
    initializeBookingSteps();
    
    // Initialize payment method selection
    initializePaymentMethods();
}

/**
 * Handle booking form submission
 */
async function handleBookingSubmission(event) {
    event.preventDefault();
    
    const form = event.target;
    
    // Validate form before submission
    if (!validateBookingForm(form)) {
        showNotification('Mohon lengkapi semua data yang diperlukan', 'error');
        return;
    }
    
    // Show booking confirmation dialog
    const confirmed = await showBookingConfirmation();
    if (!confirmed) return;
    
    const formData = new FormData(form);
    formData.append('action', 'create_booking');
    
    try {
        const submitButton = form.querySelector('button[type="submit"]');
        showLoading(submitButton);
        
        const response = await fetch(GuestSystem.endpoints.bookings, {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            showBookingSuccess(result.data);
        } else {
            showNotification(result.message || 'Gagal melakukan reservasi', 'error');
        }
    } catch (error) {
        console.error('Error submitting booking:', error);
        showNotification('Terjadi kesalahan pada server', 'error');
    } finally {
        const submitButton = form.querySelector('button[type="submit"]');
        hideLoading(submitButton);
    }
}

/**
 * Show booking confirmation dialog
 */
function showBookingConfirmation() {
    const pricingData = GuestSystem.currentData.pricingBreakdown;
    const roomData = GuestSystem.currentData.selectedRoom;
    
    const checkinDate = document.querySelector('[name="checkin_date"]')?.value;
    const checkoutDate = document.querySelector('[name="checkout_date"]')?.value;
    const guestName = `${document.querySelector('[name="first_name"]')?.value} ${document.querySelector('[name="last_name"]')?.value}`;
    
    const confirmationMessage = `
        Konfirmasi Reservasi
        
        Tamu: ${guestName}
        Kamar: ${roomData}
        Check-in: ${formatDate(checkinDate)}
        Check-out: ${formatDate(checkoutDate)}
        Total: ${formatCurrency(pricingData.total)}
        
        Apakah data reservasi sudah benar?
    `;
    
    return confirm(confirmationMessage);
}

/**
 * Show booking success message
 */
function showBookingSuccess(bookingData) {
    const successHTML = `
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <h4 class="alert-heading">
                <i class="fas fa-check-circle me-2"></i>
                Reservasi Berhasil!
            </h4>
            <p>Terima kasih! Reservasi Anda telah berhasil dibuat.</p>
            <hr>
            <div class="row">
                <div class="col-md-6">
                    <p class="mb-1"><strong>Nomor Booking:</strong> ${bookingData.booking_number}</p>
                    <p class="mb-1"><strong>Status:</strong> ${bookingData.status}</p>
                </div>
                <div class="col-md-6">
                    <p class="mb-1"><strong>Total:</strong> ${formatCurrency(bookingData.total_amount)}</p>
                    <p class="mb-1"><strong>Batas Pembayaran:</strong> ${formatDate(bookingData.payment_deadline)}</p>
                </div>
            </div>
            <div class="mt-3">
                <a href="guest/mybookings.php" class="btn btn-primary me-2">
                    <i class="fas fa-list me-1"></i>
                    Lihat Booking Saya
                </a>
                <button class="btn btn-outline-primary" onclick="printBookingConfirmation('${bookingData.booking_number}')">
                    <i class="fas fa-print me-1"></i>
                    Cetak Konfirmasi
                </button>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    `;
    
    // Clear form and show success message
    const form = document.querySelector('.booking-form');
    if (form) {
        form.reset();
        clearAllDisplays();
    }
    
    // Insert success message at top of page
    const container = document.querySelector('.main-container') || document.body;
    container.insertAdjacentHTML('afterbegin', successHTML);
    
    // Scroll to top
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

/**
 * ==========================================================================
 * BOOKING CANCELLATION
 * ==========================================================================
 */

/**
 * Handle booking cancellation with confirmation
 */
async function handleBookingCancellation(event) {
    event.preventDefault();
    
    const button = event.target.closest('.cancel-booking-btn');
    const bookingId = button.dataset.bookingId;
    const bookingNumber = button.dataset.bookingNumber;
    
    if (!bookingId) {
        showNotification('ID booking tidak ditemukan', 'error');
        return;
    }
    
    // Show detailed cancellation confirmation
    const confirmed = await showCancellationConfirmation(bookingNumber);
    if (!confirmed) return;
    
    try {
        showLoading(button);
        
        const formData = new FormData();
        formData.append('action', 'cancel_booking');
        formData.append('booking_id', bookingId);
        formData.append('cancellation_reason', document.querySelector('#cancellation-reason')?.value || '');
        
        const response = await fetch(GuestSystem.endpoints.bookings, {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            showCancellationSuccess(result.data);
            
            // Update UI - remove booking card or update status
            updateBookingStatus(bookingId, 'cancelled');
        } else {
            showNotification(result.message || 'Gagal membatalkan reservasi', 'error');
        }
    } catch (error) {
        console.error('Error cancelling booking:', error);
        showNotification('Terjadi kesalahan pada server', 'error');
    } finally {
        hideLoading(button);
    }
}

/**
 * Show detailed cancellation confirmation dialog
 */
function showCancellationConfirmation(bookingNumber) {
    return new Promise((resolve) => {
        const modalHTML = `
            <div class="modal fade" id="cancellationModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header bg-warning text-dark">
                            <h5 class="modal-title">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                Konfirmasi Pembatalan
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-warning">
                                <strong>Perhatian!</strong> Pembatalan reservasi tidak dapat dibatalkan.
                            </div>
                            
                            <p>Anda akan membatalkan reservasi:</p>
                            <p><strong>Booking #${bookingNumber}</strong></p>
                            
                            <div class="mb-3">
                                <label for="cancellation-reason" class="form-label">
                                    Alasan Pembatalan (Opsional):
                                </label>
                                <textarea class="form-control" id="cancellation-reason" rows="3" 
                                         placeholder="Masukkan alasan pembatalan..."></textarea>
                            </div>
                            
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                <small>
                                    Refund akan diproses sesuai dengan kebijakan pembatalan hotel.
                                    Silakan hubungi customer service untuk informasi lebih lanjut.
                                </small>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                Batal
                            </button>
                            <button type="button" class="btn btn-danger" id="confirmCancellation">
                                <i class="fas fa-times me-1"></i>
                                Ya, Batalkan Reservasi
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        // Remove existing modal if any
        const existingModal = document.querySelector('#cancellationModal');
        if (existingModal) {
            existingModal.remove();
        }
        
        // Add new modal
        document.body.insertAdjacentHTML('beforeend', modalHTML);
        
        const modal = new bootstrap.Modal(document.getElementById('cancellationModal'));
        modal.show();
        
        // Handle confirmation
        document.getElementById('confirmCancellation').addEventListener('click', () => {
            modal.hide();
            resolve(true);
        });
        
        // Handle modal close
        document.getElementById('cancellationModal').addEventListener('hidden.bs.modal', () => {
            resolve(false);
            document.getElementById('cancellationModal').remove();
        });
    });
}

/**
 * Show cancellation success message
 */
function showCancellationSuccess(cancellationData) {
    const successMessage = `
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <h5 class="alert-heading">
                <i class="fas fa-check-circle me-2"></i>
                Pembatalan Berhasil
            </h5>
            <p>Reservasi #${cancellationData.booking_number} telah berhasil dibatalkan.</p>
            <div class="mt-2">
                <small class="text-muted">
                    <i class="fas fa-clock me-1"></i>
                    Refund akan diproses dalam 3-5 hari kerja.
                </small>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    `;
    
    // Show at top of page
    const container = document.querySelector('.main-container') || document.body;
    container.insertAdjacentHTML('afterbegin', successMessage);
    
    // Auto-remove after 5 seconds
    setTimeout(() => {
        const alert = container.querySelector('.alert-success');
        if (alert) {
            alert.remove();
        }
    }, 5000);
}

/**
 * ==========================================================================
 * UTILITY FUNCTIONS
 * ==========================================================================
 */

/**
 * Initialize form validation
 */
function initializeFormValidation() {
    const forms = document.querySelectorAll('.booking-form');
    forms.forEach(form => {
        const inputs = form.querySelectorAll('input, select, textarea');
        inputs.forEach(input => {
            input.addEventListener('blur', () => validateField(input));
            input.addEventListener('input', () => clearFieldError(input));
        });
    });
}

/**
 * Validate booking form
 */
function validateBookingForm(form) {
    let isValid = true;
    const inputs = form.querySelectorAll('input, select, textarea');
    
    inputs.forEach(input => {
        if (!validateField(input)) {
            isValid = false;
        }
    });
    
    // Additional validations
    if (!GuestSystem.currentData.selectedRoom) {
        showNotification('Silakan pilih kamar terlebih dahulu', 'warning');
        isValid = false;
    }
    
    // Terms and conditions
    const termsCheckbox = form.querySelector('#terms-conditions');
    if (termsCheckbox && !termsCheckbox.checked) {
        showFieldError(termsCheckbox, 'Anda harus menyetujui syarat dan ketentuan');
        isValid = false;
    }
    
    return isValid;
}

/**
 * Validate individual field
 */
function validateField(field) {
    const value = field.value.trim();
    const fieldName = field.name || field.id;
    const rules = GuestSystem.validationRules;
    
    clearFieldError(field);
    
    // Required field validation
    if (rules.required.includes(fieldName) && !value) {
        showFieldError(field, 'Field ini wajib diisi');
        return false;
    }
    
    // Email validation
    if (rules.email.includes(fieldName) && value) {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailRegex.test(value)) {
            showFieldError(field, 'Format email tidak valid');
            return false;
        }
    }
    
    // Phone validation
    if (rules.phone.includes(fieldName) && value) {
        const phoneRegex = /^[\+]?[0-9\-\(\)\s]+$/;
        if (!phoneRegex.test(value) || value.replace(/\D/g, '').length < 10) {
            showFieldError(field, 'Format nomor telepon tidak valid');
            return false;
        }
    }
    
    // Date validation
    if (rules.date.includes(fieldName) && value) {
        const date = new Date(value);
        if (isNaN(date.getTime())) {
            showFieldError(field, 'Format tanggal tidak valid');
            return false;
        }
    }
    
    // Minimum length validation
    if (rules.minLength[fieldName] && value) {
        if (value.length < rules.minLength[fieldName]) {
            showFieldError(field, `Minimal ${rules.minLength[fieldName]} karakter`);
            return false;
        }
    }
    
    return true;
}

/**
 * Show field error
 */
function showFieldError(field, message) {
    field.classList.add('is-invalid');
    
    const existingError = field.parentNode.querySelector('.invalid-feedback');
    if (existingError) {
        existingError.remove();
    }
    
    const errorDiv = document.createElement('div');
    errorDiv.className = 'invalid-feedback';
    errorDiv.textContent = message;
    field.parentNode.appendChild(errorDiv);
}

/**
 * Clear field error
 */
function clearFieldError(field) {
    field.classList.remove('is-invalid');
    const errorMessage = field.parentNode.querySelector('.invalid-feedback');
    if (errorMessage) {
        errorMessage.remove();
    }
}

/**
 * Set default booking dates
 */
function setDefaultBookingDates() {
    const checkinField = document.querySelector('[name="checkin_date"]');
    const checkoutField = document.querySelector('[name="checkout_date"]');
    
    if (checkinField && !checkinField.value) {
        const today = new Date();
        checkinField.value = today.toISOString().split('T')[0];
        checkinField.min = today.toISOString().split('T')[0];
    }
    
    if (checkoutField && !checkoutField.value) {
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        checkoutField.value = tomorrow.toISOString().split('T')[0];
        checkoutField.min = tomorrow.toISOString().split('T')[0];
    }
}

/**
 * Load initial data
 */
async function loadInitialData() {
    // Any initial data loading can be done here
}

/**
 * Clear all displays
 */
function clearAllDisplays() {
    const displays = ['.room-details-container', '.price-breakdown-container'];
    displays.forEach(selector => {
        const element = document.querySelector(selector);
        if (element) {
            element.classList.add('d-none');
        }
    });
    
    GuestSystem.currentData.selectedRoom = null;
    GuestSystem.currentData.pricingBreakdown = {};
}

/**
 * Show loading state on element
 */
function showLoading(element) {
    if (!element) return;
    
    element.disabled = true;
    element.dataset.originalText = element.innerHTML;
    element.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Memproses...';
}

/**
 * Hide loading state on element
 */
function hideLoading(element) {
    if (!element) return;
    
    element.disabled = false;
    if (element.dataset.originalText) {
        element.innerHTML = element.dataset.originalText;
        delete element.dataset.originalText;
    }
}

/**
 * Show notification to user
 */
function showNotification(message, type = 'info') {
    const icons = {
        success: '✅',
        error: '❌',
        warning: '⚠️',
        info: 'ℹ️'
    };
    
    const icon = icons[type] || icons.info;
    alert(`${icon} ${message}`);
    
    console.log(`Notification [${type}]: ${message}`);
}

/**
 * Format currency value
 */
function formatCurrency(amount) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0
    }).format(amount);
}

/**
 * Format date value
 */
function formatDate(dateString) {
    if (!dateString) return '-';
    
    const date = new Date(dateString);
    return new Intl.DateTimeFormat('id-ID', {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    }).format(date);
}

/**
 * Debounce function
 */
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

// Helper functions for additional features
function showRoomDetailsLoading() {
    const container = document.querySelector('.room-details-container');
    if (container) {
        container.innerHTML = '<div class="text-center p-4"><i class="fas fa-spinner fa-spin"></i> Memuat...</div>';
        container.classList.remove('d-none');
    }
}

function showPricingLoading() {
    const container = document.querySelector('.price-breakdown-container');
    if (container) {
        container.innerHTML = '<div class="text-center p-4"><i class="fas fa-spinner fa-spin"></i> Menghitung harga...</div>';
        container.classList.remove('d-none');
    }
}

function clearPriceBreakdown() {
    const container = document.querySelector('.price-breakdown-container');
    if (container) {
        container.classList.add('d-none');
    }
    
    updateBookingTotal(0);
}

function createPriceBreakdownContainer() {
    if (document.querySelector('.price-breakdown-container')) return;
    
    const container = document.createElement('div');
    container.className = 'price-breakdown-container d-none mt-3';
    
    const bookingSection = document.querySelector('.booking-section');
    if (bookingSection) {
        bookingSection.appendChild(container);
    }
}

function updateBookingForm(roomId) {
    const roomField = document.querySelector('[name="room_id"]');
    if (roomField) {
        roomField.value = roomId;
    }
}

function initializeLazyLoading() {
    // Implementation for lazy loading images
}

function initializeRoomComparison() {
    // Implementation for room comparison feature
}

function initializeBookingSteps() {
    // Implementation for multi-step booking form
}

function initializePaymentMethods() {
    // Implementation for payment method selection
}

function toggleSpecialRequests() {
    // Implementation for special requests toggle
}

function filterRooms() {
    // Implementation for room filtering
}

function searchRooms() {
    // Implementation for room search
}

function validatePromoCode() {
    // Implementation for promo code validation
}

function validateTermsAcceptance() {
    // Implementation for terms acceptance validation
}

function updateBookingStatus(bookingId, status) {
    // Implementation for updating booking status in UI
}

function printBookingConfirmation(bookingNumber) {
    // Implementation for printing booking confirmation
}

function startAutoSlide() {
    // Implementation for auto-slide in gallery
}

function toggleFullscreen() {
    // Implementation for fullscreen gallery
}

/**
 * ==========================================================================
 * EXPOSE GLOBAL FUNCTIONS
 * ==========================================================================
 */

// Expose commonly used functions globally for HTML onclick handlers
window.GuestSystem = GuestSystem;
window.openRoomGallery = openRoomGallery;
window.goToImage = goToImage;
window.previousImage = previousImage;
window.nextImage = nextImage;
window.toggleFullscreen = toggleFullscreen;
window.calculateBookingCost = calculateBookingCost;
window.printBookingConfirmation = printBookingConfirmation;

console.log('🎉 Guest System JavaScript loaded successfully!');