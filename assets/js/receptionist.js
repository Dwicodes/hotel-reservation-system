/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - RECEPTIONIST JAVASCRIPT
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: JavaScript functions for receptionist panel operations
 * Dependencies: None (Pure JavaScript)
 * ============================================================================
 */

'use strict';

/**
 * ==========================================================================
 * GLOBAL VARIABLES & CONFIGURATION
 * ==========================================================================
 */
const ReceptionistSystem = {
    // API endpoints
    endpoints: {
        guests: 'api/guests.php',
        rooms: 'api/rooms.php',
        bookings: 'api/bookings.php',
        checkin: 'api/checkin.php',
        checkout: 'api/checkout.php',
        availability: 'api/availability.php',
        pricing: 'api/pricing.php'
    },
    
    // Current data state
    currentData: {
        guests: [],
        rooms: [],
        selectedGuest: null,
        selectedRoom: null,
        bookingDetails: {}
    },
    
    // Form validation rules
    validationRules: {
        required: ['guest_id', 'room_id', 'checkin_date', 'checkout_date', 'id_number'],
        date: ['checkin_date', 'checkout_date'],
        number: ['total_amount', 'paid_amount'],
        idNumber: ['id_number']
    },
    
    // Room pricing cache
    roomPricing: new Map(),
    
    // Auto-save interval
    autoSaveInterval: null
};

/**
 * ==========================================================================
 * INITIALIZATION - SETUP DOM AFTER PAGE LOAD
 * ==========================================================================
 */
document.addEventListener('DOMContentLoaded', function() {
    console.log('🔧 Receptionist System JavaScript initialized');
    
    // Initialize all receptionist functions
    initializeEventListeners();
    initializeFormValidation();
    initializeGuestSearch();
    initializePricingCalculator();
    initializeCheckInOut();
    loadInitialData();
    
    console.log('✅ Receptionist panel ready');
});

/**
 * Initialize all event listeners for receptionist panel
 */
function initializeEventListeners() {
    // Guest search functionality
    const guestSearchInputs = document.querySelectorAll('.guest-search');
    guestSearchInputs.forEach(input => {
        input.addEventListener('input', debounce(handleGuestSearch, 300));
        input.addEventListener('blur', validateGuestSelection);
    });
    
    // ID number search
    const idSearchInputs = document.querySelectorAll('.id-search');
    idSearchInputs.forEach(input => {
        input.addEventListener('input', debounce(handleIdNumberSearch, 500));
        input.addEventListener('blur', validateIdNumber);
    });
    
    // Room selection
    const roomSelects = document.querySelectorAll('.room-select');
    roomSelects.forEach(select => {
        select.addEventListener('change', handleRoomSelection);
    });
    
    // Date inputs for stay duration calculation
    const dateInputs = document.querySelectorAll('.stay-date');
    dateInputs.forEach(input => {
        input.addEventListener('change', calculateStayDuration);
    });
    
    // Check-in/Check-out forms
    const checkinForms = document.querySelectorAll('.checkin-form');
    checkinForms.forEach(form => {
        form.addEventListener('submit', handleCheckIn);
    });
    
    const checkoutForms = document.querySelectorAll('.checkout-form');
    checkoutForms.forEach(form => {
        form.addEventListener('submit', handleCheckOut);
    });
    
    // Payment calculation
    const paymentInputs = document.querySelectorAll('.payment-input');
    paymentInputs.forEach(input => {
        input.addEventListener('input', calculatePaymentBalance);
    });
    
    // Quick actions
    const quickActionButtons = document.querySelectorAll('.quick-action');
    quickActionButtons.forEach(button => {
        button.addEventListener('click', handleQuickAction);
    });
    
    // Auto-save functionality
    const autoSaveForms = document.querySelectorAll('.auto-save-form');
    autoSaveForms.forEach(form => {
        const inputs = form.querySelectorAll('input, select, textarea');
        inputs.forEach(input => {
            input.addEventListener('change', scheduleAutoSave);
        });
    });
}

/**
 * ==========================================================================
 * GUEST SEARCH & AUTO-FILL FUNCTIONALITY
 * ==========================================================================
 */

/**
 * Initialize guest search functionality
 */
function initializeGuestSearch() {
    // Create guest search dropdown containers
    const guestSearchInputs = document.querySelectorAll('.guest-search');
    guestSearchInputs.forEach(input => {
        createGuestSearchDropdown(input);
    });
}

/**
 * Create dropdown container for guest search results
 */
function createGuestSearchDropdown(input) {
    const container = input.parentNode;
    container.style.position = 'relative';
    
    const dropdown = document.createElement('div');
    dropdown.className = 'guest-search-dropdown position-absolute w-100 bg-white border border-top-0 shadow-sm d-none';
    dropdown.style.zIndex = '1000';
    dropdown.style.maxHeight = '200px';
    dropdown.style.overflowY = 'auto';
    
    container.appendChild(dropdown);
    
    // Store reference for later use
    input.searchDropdown = dropdown;
}

/**
 * Handle guest search input
 */
async function handleGuestSearch(event) {
    const input = event.target;
    const searchTerm = input.value.trim();
    const dropdown = input.searchDropdown;
    
    if (searchTerm.length < 2) {
        hideGuestSearchDropdown(dropdown);
        return;
    }
    
    try {
        showGuestSearchLoading(dropdown);
        
        const response = await fetch(`${ReceptionistSystem.endpoints.guests}?action=search&term=${encodeURIComponent(searchTerm)}`);
        const result = await response.json();
        
        if (result.success && result.data) {
            displayGuestSearchResults(dropdown, result.data, input);
        } else {
            showGuestSearchNoResults(dropdown);
        }
    } catch (error) {
        console.error('Error searching guests:', error);
        showGuestSearchError(dropdown);
    }
}

/**
 * Handle ID number search and auto-fill
 */
async function handleIdNumberSearch(event) {
    const input = event.target;
    const idNumber = input.value.trim();
    
    if (idNumber.length < 10) {
        clearGuestAutoFill();
        return;
    }
    
    try {
        showIdSearchLoading(input);
        
        const response = await fetch(`${ReceptionistSystem.endpoints.guests}?action=search_by_id&id_number=${encodeURIComponent(idNumber)}`);
        const result = await response.json();
        
        if (result.success && result.data) {
            autoFillGuestData(result.data);
            showNotification('Data tamu ditemukan dan diisi otomatis', 'success');
        } else {
            clearGuestAutoFill();
            showIdSearchNotFound(input);
        }
    } catch (error) {
        console.error('Error searching by ID number:', error);
        clearGuestAutoFill();
        showNotification('Terjadi kesalahan saat mencari data tamu', 'error');
    } finally {
        hideIdSearchLoading(input);
    }
}

/**
 * Auto-fill guest data from search result
 */
function autoFillGuestData(guestData) {
    // Store selected guest data
    ReceptionistSystem.currentData.selectedGuest = guestData;
    
    // Fill form fields
    const fieldMappings = {
        'guest_id': guestData.id,
        'guest_name': `${guestData.first_name} ${guestData.last_name}`,
        'first_name': guestData.first_name,
        'last_name': guestData.last_name,
        'email': guestData.email,
        'phone': guestData.phone,
        'id_number': guestData.id_number,
        'address': guestData.address,
        'nationality': guestData.nationality,
        'guest_type': guestData.guest_type || 'individual'
    };
    
    Object.keys(fieldMappings).forEach(fieldName => {
        const field = document.querySelector(`[name="${fieldName}"]`);
        if (field && fieldMappings[fieldName]) {
            field.value = fieldMappings[fieldName];
            
            // Trigger change event for dependent calculations
            field.dispatchEvent(new Event('change', { bubbles: true }));
            
            // Mark field as auto-filled
            field.classList.add('auto-filled');
            
            // Remove validation errors
            clearFieldError(field);
        }
    });
    
    // Show guest info card
    displayGuestInfoCard(guestData);
    
    // Update guest history if available
    loadGuestHistory(guestData.id);
    
    console.log('Guest data auto-filled:', guestData);
}

/**
 * Display guest information card
 */
function displayGuestInfoCard(guestData) {
    const guestInfoContainer = document.querySelector('.guest-info-card');
    if (!guestInfoContainer) return;
    
    guestInfoContainer.innerHTML = `
        <div class="card border-primary">
            <div class="card-header bg-primary text-white">
                <h6 class="mb-0">
                    <i class="fas fa-user me-2"></i>
                    Informasi Tamu
                </h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Nama:</strong> ${guestData.first_name} ${guestData.last_name}</p>
                        <p class="mb-1"><strong>Email:</strong> ${guestData.email}</p>
                        <p class="mb-1"><strong>Telepon:</strong> ${guestData.phone}</p>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>No. Identitas:</strong> ${guestData.id_number}</p>
                        <p class="mb-1"><strong>Kewarganegaraan:</strong> ${guestData.nationality}</p>
                        <p class="mb-1"><strong>Tipe Tamu:</strong> ${guestData.guest_type}</p>
                    </div>
                </div>
                ${guestData.last_visit ? `
                    <div class="mt-2">
                        <small class="text-muted">
                            <i class="fas fa-history me-1"></i>
                            Kunjungan terakhir: ${formatDate(guestData.last_visit)}
                        </small>
                    </div>
                ` : ''}
            </div>
        </div>
    `;
    
    guestInfoContainer.classList.remove('d-none');
}

/**
 * Clear guest auto-fill data
 */
function clearGuestAutoFill() {
    ReceptionistSystem.currentData.selectedGuest = null;
    
    // Clear auto-filled fields
    const autoFilledFields = document.querySelectorAll('.auto-filled');
    autoFilledFields.forEach(field => {
        if (field.name !== 'id_number') { // Keep ID number as user typed it
            field.value = '';
        }
        field.classList.remove('auto-filled');
    });
    
    // Hide guest info card
    const guestInfoContainer = document.querySelector('.guest-info-card');
    if (guestInfoContainer) {
        guestInfoContainer.classList.add('d-none');
    }
    
    // Clear guest history
    clearGuestHistory();
}

/**
 * ==========================================================================
 * ROOM SELECTION & PRICING CALCULATOR
 * ==========================================================================
 */

/**
 * Initialize pricing calculator
 */
function initializePricingCalculator() {
    // Load room pricing data
    loadRoomPricing();
    
    // Set default dates if not set
    setDefaultDates();
}

/**
 * Load room pricing data
 */
async function loadRoomPricing() {
    try {
        const response = await fetch(`${ReceptionistSystem.endpoints.pricing}?action=get_all`);
        const result = await response.json();
        
        if (result.success && result.data) {
            // Store pricing data in Map for quick lookup
            result.data.forEach(room => {
                ReceptionistSystem.roomPricing.set(room.id, {
                    basePrice: parseFloat(room.price),
                    weekendMultiplier: parseFloat(room.weekend_multiplier || 1.2),
                    seasonMultiplier: parseFloat(room.season_multiplier || 1.0),
                    discountRules: room.discount_rules || []
                });
            });
            
            console.log('Room pricing data loaded');
        }
    } catch (error) {
        console.error('Error loading room pricing:', error);
    }
}

/**
 * Handle room selection and update pricing
 */
function handleRoomSelection(event) {
    const select = event.target;
    const roomId = parseInt(select.value);
    
    if (!roomId) {
        clearPricingDisplay();
        return;
    }
    
    // Store selected room
    ReceptionistSystem.currentData.selectedRoom = roomId;
    
    // Update room details display
    displayRoomDetails(roomId);
    
    // Recalculate pricing
    calculateStayDuration();
}

/**
 * Display room details
 */
function displayRoomDetails(roomId) {
    const roomDetailsContainer = document.querySelector('.room-details-card');
    if (!roomDetailsContainer) return;
    
    // Find room data
    const roomData = ReceptionistSystem.currentData.rooms.find(room => room.id === roomId);
    if (!roomData) return;
    
    const pricingData = ReceptionistSystem.roomPricing.get(roomId);
    
    roomDetailsContainer.innerHTML = `
        <div class="card border-success">
            <div class="card-header bg-success text-white">
                <h6 class="mb-0">
                    <i class="fas fa-bed me-2"></i>
                    Detail Kamar
                </h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Nomor Kamar:</strong> ${roomData.room_number}</p>
                        <p class="mb-1"><strong>Tipe Kamar:</strong> ${roomData.room_type}</p>
                        <p class="mb-1"><strong>Kapasitas:</strong> ${roomData.capacity} orang</p>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Harga Dasar:</strong> ${formatCurrency(pricingData?.basePrice || roomData.price)}</p>
                        <p class="mb-1"><strong>Status:</strong> <span class="badge bg-success">Tersedia</span></p>
                        <p class="mb-1"><strong>Fasilitas:</strong> ${roomData.amenities || 'Standard'}</p>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    roomDetailsContainer.classList.remove('d-none');
}

/**
 * Calculate stay duration and total cost
 */
function calculateStayDuration() {
    const checkinInput = document.querySelector('[name="checkin_date"]');
    const checkoutInput = document.querySelector('[name="checkout_date"]');
    const roomSelect = document.querySelector('[name="room_id"]');
    
    if (!checkinInput || !checkoutInput || !roomSelect) return;
    
    const checkinDate = new Date(checkinInput.value);
    const checkoutDate = new Date(checkoutInput.value);
    const roomId = parseInt(roomSelect.value);
    
    // Validate dates
    if (!checkinDate || !checkoutDate || !roomId) {
        clearPricingDisplay();
        return;
    }
    
    if (checkoutDate <= checkinDate) {
        showFieldError(checkoutInput, 'Tanggal check-out harus setelah check-in');
        clearPricingDisplay();
        return;
    }
    
    // Calculate duration in nights
    const timeDiff = checkoutDate.getTime() - checkinDate.getTime();
    const nights = Math.ceil(timeDiff / (1000 * 3600 * 24));
    
    if (nights > 30) {
        showFieldError(checkoutInput, 'Maksimal 30 malam per reservasi');
        return;
    }
    
    // Calculate total cost
    const totalCost = calculateTotalCost(roomId, checkinDate, checkoutDate, nights);
    
    // Update display
    updatePricingDisplay(nights, totalCost);
    
    // Update hidden fields
    updateHiddenPricingFields(nights, totalCost);
    
    console.log(`Calculated stay: ${nights} nights, total: ${totalCost}`);
}

/**
 * Calculate total cost with all factors
 */
function calculateTotalCost(roomId, checkinDate, checkoutDate, nights) {
    const pricingData = ReceptionistSystem.roomPricing.get(roomId);
    if (!pricingData) return 0;
    
    let totalCost = 0;
    let currentDate = new Date(checkinDate);
    
    // Calculate cost for each night (different rates for weekends/seasons)
    for (let i = 0; i < nights; i++) {
        let dailyRate = pricingData.basePrice;
        
        // Weekend multiplier (Friday, Saturday)
        const dayOfWeek = currentDate.getDay();
        if (dayOfWeek === 5 || dayOfWeek === 6) {
            dailyRate *= pricingData.weekendMultiplier;
        }
        
        // Season multiplier
        dailyRate *= pricingData.seasonMultiplier;
        
        totalCost += dailyRate;
        
        // Move to next day
        currentDate.setDate(currentDate.getDate() + 1);
    }
    
    // Apply discounts
    totalCost = applyDiscounts(totalCost, nights, pricingData.discountRules);
    
    return Math.round(totalCost);
}

/**
 * Apply discount rules
 */
function applyDiscounts(totalCost, nights, discountRules) {
    if (!discountRules || discountRules.length === 0) return totalCost;
    
    let discountedCost = totalCost;
    
    discountRules.forEach(rule => {
        switch (rule.type) {
            case 'long_stay':
                if (nights >= rule.min_nights) {
                    discountedCost *= (1 - rule.discount_percent / 100);
                }
                break;
            case 'early_bird':
                // Implement early bird discount logic
                break;
            case 'group':
                // Implement group discount logic
                break;
        }
    });
    
    return discountedCost;
}

/**
 * Update pricing display
 */
function updatePricingDisplay(nights, totalCost) {
    const pricingContainer = document.querySelector('.pricing-summary');
    if (!pricingContainer) return;
    
    const roomId = ReceptionistSystem.currentData.selectedRoom;
    const pricingData = ReceptionistSystem.roomPricing.get(roomId);
    const basePrice = pricingData?.basePrice || 0;
    const averagePerNight = nights > 0 ? totalCost / nights : 0;
    
    pricingContainer.innerHTML = `
        <div class="card border-info">
            <div class="card-header bg-info text-white">
                <h6 class="mb-0">
                    <i class="fas fa-calculator me-2"></i>
                    Ringkasan Biaya
                </h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-6">
                        <p class="mb-1">Durasi Menginap:</p>
                        <p class="mb-1">Harga Dasar/Malam:</p>
                        <p class="mb-1">Rata-rata/Malam:</p>
                    </div>
                    <div class="col-6 text-end">
                        <p class="mb-1"><strong>${nights} malam</strong></p>
                        <p class="mb-1">${formatCurrency(basePrice)}</p>
                        <p class="mb-1">${formatCurrency(averagePerNight)}</p>
                    </div>
                </div>
                <hr class="my-2">
                <div class="row">
                    <div class="col-6">
                        <h6 class="mb-0">Total Biaya:</h6>
                    </div>
                    <div class="col-6 text-end">
                        <h6 class="mb-0 text-primary">${formatCurrency(totalCost)}</h6>
                    </div>
                </div>
                ${basePrice * nights !== totalCost ? `
                    <small class="text-muted">
                        <i class="fas fa-info-circle me-1"></i>
                        Harga sudah termasuk penyesuaian weekend/musim
                    </small>
                ` : ''}
            </div>
        </div>
    `;
    
    pricingContainer.classList.remove('d-none');
}

/**
 * Update hidden pricing fields
 */
function updateHiddenPricingFields(nights, totalCost) {
    const nightsField = document.querySelector('[name="nights"]');
    const totalField = document.querySelector('[name="total_amount"]');
    
    if (nightsField) nightsField.value = nights;
    if (totalField) totalField.value = totalCost;
    
    // Store in booking details
    ReceptionistSystem.currentData.bookingDetails = {
        ...ReceptionistSystem.currentData.bookingDetails,
        nights: nights,
        totalAmount: totalCost
    };
}

/**
 * Clear pricing display
 */
function clearPricingDisplay() {
    const pricingContainer = document.querySelector('.pricing-summary');
    if (pricingContainer) {
        pricingContainer.classList.add('d-none');
    }
    
    const nightsField = document.querySelector('[name="nights"]');
    const totalField = document.querySelector('[name="total_amount"]');
    
    if (nightsField) nightsField.value = '';
    if (totalField) totalField.value = '';
}

/**
 * ==========================================================================
 * CHECK-IN/CHECK-OUT VALIDATION & PROCESSING
 * ==========================================================================
 */

/**
 * Initialize check-in/check-out functionality
 */
function initializeCheckInOut() {
    // Set default check-in/check-out times
    setDefaultTimes();
    
    // Initialize room availability checker
    initializeAvailabilityChecker();
}

/**
 * Handle check-in form submission
 */
async function handleCheckIn(event) {
    event.preventDefault();
    
    const form = event.target;
    const formData = new FormData(form);
    
    // Validate check-in requirements
    if (!validateCheckInForm(form)) {
        return;
    }
    
    try {
        const submitButton = form.querySelector('button[type="submit"]');
        showLoading(submitButton);
        
        // Add check-in action
        formData.append('action', 'checkin');
        
        const response = await fetch(ReceptionistSystem.endpoints.checkin, {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            showNotification('Check-in berhasil dilakukan!', 'success');
            
            // Update UI
            updateCheckInStatus(result.data);
            
            // Reset form
            form.reset();
            clearAllDisplays();
            
            // Redirect or refresh
            if (result.redirect_url) {
                window.location.href = result.redirect_url;
            }
        } else {
            showNotification(result.message || 'Gagal melakukan check-in', 'error');
        }
    } catch (error) {
        console.error('Error during check-in:', error);
        showNotification('Terjadi kesalahan pada server', 'error');
    } finally {
        const submitButton = form.querySelector('button[type="submit"]');
        hideLoading(submitButton);
    }
}

/**
 * Handle check-out form submission
 */
async function handleCheckOut(event) {
    event.preventDefault();
    
    const form = event.target;
    const formData = new FormData(form);
    
    // Validate check-out requirements
    if (!validateCheckOutForm(form)) {
        return;
    }
    
    try {
        const submitButton = form.querySelector('button[type="submit"]');
        showLoading(submitButton);
        
        // Add check-out action
        formData.append('action', 'checkout');
        
        const response = await fetch(ReceptionistSystem.endpoints.checkout, {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            showNotification('Check-out berhasil dilakukan!', 'success');
            
            // Update UI
            updateCheckOutStatus(result.data);
            
            // Show receipt or bill
            if (result.receipt_url) {
                window.open(result.receipt_url, '_blank');
            }
            
            // Reset form
            form.reset();
            clearAllDisplays();
            
        } else {
            showNotification(result.message || 'Gagal melakukan check-out', 'error');
        }
    } catch (error) {
        console.error('Error during check-out:', error);
        showNotification('Terjadi kesalahan pada server', 'error');
    } finally {
        const submitButton = form.querySelector('button[type="submit"]');
        hideLoading(submitButton);
    }
}

/**
 * Validate check-in form
 */
function validateCheckInForm(form) {
    let isValid = true;
    const errors = [];
    
    // Required fields validation
    const requiredFields = ['guest_id', 'room_id', 'checkin_date', 'total_amount'];
    requiredFields.forEach(fieldName => {
        const field = form.querySelector(`[name="${fieldName}"]`);
        if (!field || !field.value.trim()) {
            isValid = false;
            errors.push(`Field ${fieldName} wajib diisi`);
            if (field) showFieldError(field, 'Field ini wajib diisi');
        }
    });
    
    // Guest data validation
    if (!ReceptionistSystem.currentData.selectedGuest) {
        isValid = false;
        errors.push('Data tamu belum dipilih atau tidak valid');
        showNotification('Silakan pilih tamu terlebih dahulu', 'warning');
    }
    
    // Room availability validation
    const roomField = form.querySelector('[name="room_id"]');
    if (roomField && roomField.value) {
        if (!validateRoomAvailability(roomField.value)) {
            isValid = false;
            errors.push('Kamar tidak tersedia untuk tanggal yang dipilih');
            showFieldError(roomField, 'Kamar tidak tersedia');
        }
    }
    
    // Date validation
    const checkinDate = new Date(form.querySelector('[name="checkin_date"]')?.value);
    const checkoutDate = new Date(form.querySelector('[name="checkout_date"]')?.value);
    
    if (checkinDate && checkoutDate) {
        if (checkoutDate <= checkinDate) {
            isValid = false;
            errors.push('Tanggal check-out harus setelah check-in');
        }
        
        if (checkinDate < new Date().setHours(0, 0, 0, 0)) {
            isValid = false;
            errors.push('Tanggal check-in tidak boleh di masa lalu');
        }
    }
    
    // Payment validation
    const totalAmount = parseFloat(form.querySelector('[name="total_amount"]')?.value || 0);
    const paidAmount = parseFloat(form.querySelector('[name="paid_amount"]')?.value || 0);
    
    if (totalAmount > 0 && paidAmount < totalAmount * 0.1) { // Minimum 10% deposit
        isValid = false;
        errors.push('Pembayaran minimal 10% dari total biaya');
        showNotification('Diperlukan deposit minimal 10%', 'warning');
    }
    
    if (!isValid) {
        console.log('Check-in validation errors:', errors);
    }
    
    return isValid;
}

/**
 * Validate check-out form
 */
function validateCheckOutForm(form) {
    let isValid = true;
    const errors = [];
    
    // Booking ID validation
    const bookingIdField = form.querySelector('[name="booking_id"]');
    if (!bookingIdField || !bookingIdField.value) {
        isValid = false;
        errors.push('Booking ID tidak ditemukan');
        showNotification('Silakan pilih booking yang akan di-check-out', 'warning');
    }
    
    // Room condition validation
    const roomConditionField = form.querySelector('[name="room_condition"]');
    if (!roomConditionField || !roomConditionField.value) {
        isValid = false;
        errors.push('Kondisi kamar harus diisi');
        if (roomConditionField) showFieldError(roomConditionField, 'Pilih kondisi kamar');
    }
    
    // Payment settlement validation
    const outstandingAmount = parseFloat(form.querySelector('[name="outstanding_amount"]')?.value || 0);
    const finalPayment = parseFloat(form.querySelector('[name="final_payment"]')?.value || 0);
    
    if (outstandingAmount > 0 && finalPayment !== outstandingAmount) {
        const confirmed = confirm(
            `Masih ada sisa pembayaran ${formatCurrency(outstandingAmount - finalPayment)}. ` +
            'Apakah Anda yakin ingin melanjutkan check-out?'
        );
        
        if (!confirmed) {
            isValid = false;
        }
    }
    
    if (!isValid) {
        console.log('Check-out validation errors:', errors);
    }
    
    return isValid;
}

/**
 * Validate room availability
 */
function validateRoomAvailability(roomId) {
    // This would typically make an API call to check real-time availability
    // For now, we'll assume available if room is selected
    return roomId && ReceptionistSystem.currentData.selectedRoom === parseInt(roomId);
}

/**
 * ==========================================================================
 * PAYMENT CALCULATION
 * ==========================================================================
 */

/**
 * Calculate payment balance and outstanding amount
 */
function calculatePaymentBalance() {
    const totalAmountField = document.querySelector('[name="total_amount"]');
    const paidAmountField = document.querySelector('[name="paid_amount"]');
    const outstandingField = document.querySelector('[name="outstanding_amount"]');
    
    if (!totalAmountField || !paidAmountField) return;
    
    const totalAmount = parseFloat(totalAmountField.value || 0);
    const paidAmount = parseFloat(paidAmountField.value || 0);
    const outstanding = totalAmount - paidAmount;
    
    if (outstandingField) {
        outstandingField.value = Math.max(0, outstanding);
    }
    
    // Update payment status display
    updatePaymentStatusDisplay(totalAmount, paidAmount, outstanding);
    
    // Validate payment amount
    if (paidAmount > totalAmount) {
        showFieldError(paidAmountField, 'Pembayaran melebihi total biaya');
    } else if (paidAmount < 0) {
        showFieldError(paidAmountField, 'Jumlah pembayaran tidak valid');
    } else {
        clearFieldError(paidAmountField);
    }
}

/**
 * Update payment status display
 */
function updatePaymentStatusDisplay(total, paid, outstanding) {
    const paymentStatusContainer = document.querySelector('.payment-status');
    if (!paymentStatusContainer) return;
    
    const paymentPercentage = total > 0 ? (paid / total) * 100 : 0;
    
    let statusClass = 'bg-danger';
    let statusText = 'Belum Bayar';
    
    if (paymentPercentage >= 100) {
        statusClass = 'bg-success';
        statusText = 'Lunas';
    } else if (paymentPercentage >= 50) {
        statusClass = 'bg-warning';
        statusText = 'Sebagian';
    } else if (paymentPercentage > 0) {
        statusClass = 'bg-info';
        statusText = 'Deposit';
    }
    
    paymentStatusContainer.innerHTML = `
        <div class="card">
            <div class="card-header ${statusClass} text-white">
                <h6 class="mb-0">
                    <i class="fas fa-credit-card me-2"></i>
                    Status Pembayaran: ${statusText}
                </h6>
            </div>
            <div class="card-body">
                <div class="row mb-2">
                    <div class="col-6">Total Biaya:</div>
                    <div class="col-6 text-end"><strong>${formatCurrency(total)}</strong></div>
                </div>
                <div class="row mb-2">
                    <div class="col-6">Sudah Dibayar:</div>
                    <div class="col-6 text-end">${formatCurrency(paid)}</div>
                </div>
                <div class="row mb-2">
                    <div class="col-6">Sisa Pembayaran:</div>
                    <div class="col-6 text-end text-danger"><strong>${formatCurrency(outstanding)}</strong></div>
                </div>
                <div class="progress mt-2">
                    <div class="progress-bar ${statusClass}" style="width: ${paymentPercentage}%"></div>
                </div>
                <small class="text-muted">Progress: ${paymentPercentage.toFixed(1)}%</small>
            </div>
        </div>
    `;
}

/**
 * ==========================================================================
 * QUICK ACTIONS
 * ==========================================================================
 */

/**
 * Handle quick action buttons
 */
function handleQuickAction(event) {
    const button = event.target.closest('.quick-action');
    const action = button.dataset.action;
    
    switch (action) {
        case 'clear-form':
            clearCurrentForm(button);
            break;
        case 'save-draft':
            saveDraftData(button);
            break;
        case 'load-draft':
            loadDraftData(button);
            break;
        case 'check-availability':
            checkRoomAvailability(button);
            break;
        case 'guest-history':
            showGuestHistory(button);
            break;
        case 'print-receipt':
            printReceipt(button);
            break;
        default:
            console.log('Unknown quick action:', action);
    }
}

/**
 * Clear current form
 */
function clearCurrentForm(button) {
    const form = button.closest('form');
    if (!form) return;
    
    const confirmed = confirm('Apakah Anda yakin ingin mengosongkan form?');
    if (!confirmed) return;
    
    form.reset();
    clearAllDisplays();
    showNotification('Form berhasil dikosongkan', 'info');
}

/**
 * Save draft data
 */
function saveDraftData(button) {
    const form = button.closest('form');
    if (!form) return;
    
    const formData = new FormData(form);
    const draftData = {};
    
    for (let [key, value] of formData.entries()) {
        draftData[key] = value;
    }
    
    // Save to localStorage
    localStorage.setItem('receptionist_draft', JSON.stringify({
        data: draftData,
        timestamp: Date.now(),
        guestData: ReceptionistSystem.currentData.selectedGuest,
        roomData: ReceptionistSystem.currentData.selectedRoom
    }));
    
    showNotification('Draft berhasil disimpan', 'success');
}

/**
 * Load draft data
 */
function loadDraftData(button) {
    const draftJson = localStorage.getItem('receptionist_draft');
    if (!draftJson) {
        showNotification('Tidak ada draft yang tersimpan', 'info');
        return;
    }
    
    try {
        const draft = JSON.parse(draftJson);
        const form = button.closest('form');
        
        if (!form) return;
        
        const confirmed = confirm('Memuat draft akan menimpa data form saat ini. Lanjutkan?');
        if (!confirmed) return;
        
        // Load form data
        Object.keys(draft.data).forEach(key => {
            const field = form.querySelector(`[name="${key}"]`);
            if (field) {
                field.value = draft.data[key];
            }
        });
        
        // Restore guest and room data
        if (draft.guestData) {
            autoFillGuestData(draft.guestData);
        }
        
        if (draft.roomData) {
            ReceptionistSystem.currentData.selectedRoom = draft.roomData;
            displayRoomDetails(draft.roomData);
        }
        
        // Recalculate pricing
        calculateStayDuration();
        
        showNotification('Draft berhasil dimuat', 'success');
        
    } catch (error) {
        console.error('Error loading draft:', error);
        showNotification('Gagal memuat draft', 'error');
    }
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
    const forms = document.querySelectorAll('.receptionist-form');
    forms.forEach(form => {
        const inputs = form.querySelectorAll('input, select, textarea');
        inputs.forEach(input => {
            input.addEventListener('blur', () => validateField(input));
            input.addEventListener('input', () => clearFieldError(input));
        });
    });
}

/**
 * Validate individual field
 */
function validateField(field) {
    const value = field.value.trim();
    const fieldName = field.name || field.id;
    const rules = ReceptionistSystem.validationRules;
    
    clearFieldError(field);
    
    // Required field validation
    if (rules.required.includes(fieldName) && !value) {
        showFieldError(field, 'Field ini wajib diisi');
        return false;
    }
    
    // Date validation
    if (rules.date.includes(fieldName) && value) {
        const date = new Date(value);
        if (isNaN(date.getTime())) {
            showFieldError(field, 'Format tanggal tidak valid');
            return false;
        }
    }
    
    // Number validation
    if (rules.number.includes(fieldName) && value) {
        if (isNaN(value) || parseFloat(value) < 0) {
            showFieldError(field, 'Harus berupa angka positif');
            return false;
        }
    }
    
    // ID Number validation
    if (rules.idNumber.includes(fieldName) && value) {
        if (value.length < 10) {
            showFieldError(field, 'Nomor identitas minimal 10 karakter');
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
 * Set default dates
 */
function setDefaultDates() {
    const checkinField = document.querySelector('[name="checkin_date"]');
    const checkoutField = document.querySelector('[name="checkout_date"]');
    
    if (checkinField && !checkinField.value) {
        const today = new Date();
        checkinField.value = today.toISOString().split('T')[0];
    }
    
    if (checkoutField && !checkoutField.value) {
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        checkoutField.value = tomorrow.toISOString().split('T')[0];
    }
}

/**
 * Set default times
 */
function setDefaultTimes() {
    const checkinTimeField = document.querySelector('[name="checkin_time"]');
    const checkoutTimeField = document.querySelector('[name="checkout_time"]');
    
    if (checkinTimeField && !checkinTimeField.value) {
        checkinTimeField.value = '14:00'; // Standard check-in time
    }
    
    if (checkoutTimeField && !checkoutTimeField.value) {
        checkoutTimeField.value = '12:00'; // Standard check-out time
    }
}

/**
 * Load initial data
 */
async function loadInitialData() {
    try {
        // Load rooms data
        const roomsResponse = await fetch(`${ReceptionistSystem.endpoints.rooms}?action=available`);
        const roomsResult = await roomsResponse.json();
        
        if (roomsResult.success) {
            ReceptionistSystem.currentData.rooms = roomsResult.data;
        }
        
    } catch (error) {
        console.error('Error loading initial data:', error);
    }
}

/**
 * Clear all displays
 */
function clearAllDisplays() {
    clearGuestAutoFill();
    clearPricingDisplay();
    
    const displays = ['.guest-info-card', '.room-details-card', '.pricing-summary', '.payment-status'];
    displays.forEach(selector => {
        const element = document.querySelector(selector);
        if (element) {
            element.classList.add('d-none');
        }
    });
}

/**
 * Schedule auto-save
 */
function scheduleAutoSave() {
    if (ReceptionistSystem.autoSaveInterval) {
        clearTimeout(ReceptionistSystem.autoSaveInterval);
    }
    
    ReceptionistSystem.autoSaveInterval = setTimeout(() => {
        const quickSaveButton = document.querySelector('[data-action="save-draft"]');
        if (quickSaveButton) {
            saveDraftData(quickSaveButton);
        }
    }, 30000); // Auto-save after 30 seconds of inactivity
}

/**
 * Show loading state on button
 */
function showLoading(button) {
    if (!button) return;
    
    button.disabled = true;
    button.dataset.originalText = button.innerHTML;
    button.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Memproses...';
}

/**
 * Hide loading state on button
 */
function hideLoading(button) {
    if (!button) return;
    
    button.disabled = false;
    if (button.dataset.originalText) {
        button.innerHTML = button.dataset.originalText;
        delete button.dataset.originalText;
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
        month: 'short',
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

// Guest search dropdown helper functions
function showGuestSearchLoading(dropdown) {
    dropdown.innerHTML = '<div class="p-2 text-center"><i class="fas fa-spinner fa-spin"></i> Mencari...</div>';
    dropdown.classList.remove('d-none');
}

function showGuestSearchNoResults(dropdown) {
    dropdown.innerHTML = '<div class="p-2 text-muted text-center">Tidak ada tamu ditemukan</div>';
    dropdown.classList.remove('d-none');
}

function showGuestSearchError(dropdown) {
    dropdown.innerHTML = '<div class="p-2 text-danger text-center">Terjadi kesalahan</div>';
    dropdown.classList.remove('d-none');
}

function hideGuestSearchDropdown(dropdown) {
    dropdown.classList.add('d-none');
}

function displayGuestSearchResults(dropdown, guests, input) {
    if (guests.length === 0) {
        showGuestSearchNoResults(dropdown);
        return;
    }
    
    const results = guests.map(guest => `
        <div class="guest-search-result p-2 border-bottom" 
             data-guest-id="${guest.id}"
             style="cursor: pointer;">
            <div class="fw-bold">${guest.first_name} ${guest.last_name}</div>
            <small class="text-muted">${guest.email} • ${guest.id_number}</small>
        </div>
    `).join('');
    
    dropdown.innerHTML = results;
    dropdown.classList.remove('d-none');
    
    // Add click listeners to results
    dropdown.querySelectorAll('.guest-search-result').forEach(result => {
        result.addEventListener('click', () => {
            const guestId = result.dataset.guestId;
            const selectedGuest = guests.find(g => g.id == guestId);
            if (selectedGuest) {
                autoFillGuestData(selectedGuest);
                input.value = `${selectedGuest.first_name} ${selectedGuest.last_name}`;
                hideGuestSearchDropdown(dropdown);
            }
        });
    });
}

function showIdSearchLoading(input) {
    input.classList.add('is-loading');
}

function hideIdSearchLoading(input) {
    input.classList.remove('is-loading');
}

function showIdSearchNotFound(input) {
    showFieldError(input, 'Tamu dengan nomor identitas ini tidak ditemukan');
}

function validateGuestSelection() {
    // Additional validation for guest selection if needed
}

function validateIdNumber(event) {
    const input = event.target;
    const idNumber = input.value.trim();
    
    if (idNumber.length > 0 && idNumber.length < 10) {
        showFieldError(input, 'Nomor identitas minimal 10 karakter');
    }
}

function loadGuestHistory(guestId) {
    // Implementation for loading guest booking history
    console.log('Loading guest history for ID:', guestId);
}

function clearGuestHistory() {
    // Implementation for clearing guest history display
    console.log('Clearing guest history');
}

function initializeAvailabilityChecker() {
    // Implementation for real-time room availability checking
    console.log('Availability checker initialized');
}

function checkRoomAvailability(button) {
    // Implementation for manual room availability check
    console.log('Checking room availability');
}

function showGuestHistory(button) {
    // Implementation for showing guest history modal
    console.log('Showing guest history');
}

function printReceipt(button) {
    // Implementation for printing receipt
    console.log('Printing receipt');
}

function updateCheckInStatus(data) {
    // Implementation for updating check-in status in UI
    console.log('Check-in status updated:', data);
}

function updateCheckOutStatus(data) {
    // Implementation for updating check-out status in UI
    console.log('Check-out status updated:', data);
}

/**
 * ==========================================================================
 * EXPOSE GLOBAL FUNCTIONS
 * ==========================================================================
 */

// Expose commonly used functions globally for HTML onclick handlers
window.ReceptionistSystem = ReceptionistSystem;
window.handleGuestSearch = handleGuestSearch;
window.handleIdNumberSearch = handleIdNumberSearch;
window.calculateStayDuration = calculateStayDuration;
window.calculatePaymentBalance = calculatePaymentBalance;
window.clearCurrentForm = clearCurrentForm;

console.log('🎉 Receptionist System JavaScript loaded successfully!');
