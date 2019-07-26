/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - MAIN JAVASCRIPT
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: Main JavaScript file for Hotel Reservation System
 * Dependencies: None (Pure JavaScript)
 * ============================================================================
 */

'use strict';

/**
 * ==========================================================================
 * GLOBAL VARIABLES & CONFIGURATION
 * ==========================================================================
 */
const HotelSystem = {
    // Configuration
    config: {
        dateFormat: 'YYYY-MM-DD',
        phoneRegex: /^(\+62|62|0)8[1-9][0-9]{6,9}$/,
        emailRegex: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
        passwordMinLength: 8,
        debounceDelay: 300,
        animationDuration: 300
    },
    
    // State management
    state: {
        activeModals: [],
        searchTimeout: null,
        currentTheme: 'light',
        isMenuOpen: false
    },
    
    // Cache DOM elements
    elements: {},
    
    // Event listeners storage
    listeners: new Map()
};

/**
 * ==========================================================================
 * INITIALIZATION
 * ==========================================================================
 */
document.addEventListener('DOMContentLoaded', function() {
    HotelSystem.init();
});

HotelSystem.init = function() {
    console.log('🏨 Hotel Reservation System - JavaScript Initialized');
    
    // Cache DOM elements
    this.cacheElements();
    
    // Initialize all modules
    this.FormValidator.init();
    this.TableManager.init();
    this.DatePicker.init();
    this.NavbarManager.init();
    this.ModalManager.init();
    this.NotificationManager.init();
    this.Utils.init();
    
    // Set up global event listeners
    this.setupGlobalEvents();
    
    console.log('✅ All modules initialized successfully');
};

HotelSystem.cacheElements = function() {
    this.elements = {
        body: document.body,
        navbar: document.querySelector('.navbar'),
        navbarToggler: document.querySelector('.navbar-toggler'),
        navbarCollapse: document.querySelector('.navbar-collapse'),
        forms: document.querySelectorAll('form'),
        tables: document.querySelectorAll('table'),
        modals: document.querySelectorAll('.modal'),
        searchInputs: document.querySelectorAll('[data-search]'),
        dateInputs: document.querySelectorAll('input[type="date"]'),
        deleteButtons: document.querySelectorAll('[data-confirm-delete]'),
        loadingElements: document.querySelectorAll('.loading')
    };
};

/**
 * ==========================================================================
 * FORM VALIDATION MODULE
 * ==========================================================================
 */
HotelSystem.FormValidator = {
    init() {
        console.log('📝 Form Validator initialized');
        this.setupFormValidation();
        this.setupRealTimeValidation();
    },
    
    setupFormValidation() {
        HotelSystem.elements.forms.forEach(form => {
            if (form.hasAttribute('data-validate')) {
                form.addEventListener('submit', this.handleFormSubmit.bind(this));
            }
        });
    },
    
    setupRealTimeValidation() {
        // Email validation
        const emailInputs = document.querySelectorAll('input[type="email"]');
        emailInputs.forEach(input => {
            input.addEventListener('blur', this.validateEmail.bind(this));
            input.addEventListener('input', this.debounce(this.validateEmail.bind(this), 500));
        });
        
        // Phone validation
        const phoneInputs = document.querySelectorAll('input[type="tel"], input[data-type="phone"]');
        phoneInputs.forEach(input => {
            input.addEventListener('blur', this.validatePhone.bind(this));
            input.addEventListener('input', this.debounce(this.validatePhone.bind(this), 500));
        });
        
        // Password validation
        const passwordInputs = document.querySelectorAll('input[type="password"]');
        passwordInputs.forEach(input => {
            input.addEventListener('input', this.debounce(this.validatePassword.bind(this), 300));
        });
        
        // Required field validation
        const requiredInputs = document.querySelectorAll('input[required], select[required], textarea[required]');
        requiredInputs.forEach(input => {
            input.addEventListener('blur', this.validateRequired.bind(this));
        });
    },
    
    handleFormSubmit(event) {
        const form = event.target;
        let isValid = true;
        
        // Clear previous validation states
        this.clearValidationStates(form);
        
        // Validate all fields
        const fields = form.querySelectorAll('input, select, textarea');
        fields.forEach(field => {
            if (!this.validateField(field)) {
                isValid = false;
            }
        });
        
        // If form is invalid, prevent submission
        if (!isValid) {
            event.preventDefault();
            event.stopPropagation();
            
            // Focus on first invalid field
            const firstInvalid = form.querySelector('.is-invalid');
            if (firstInvalid) {
                firstInvalid.focus();
                this.scrollToElement(firstInvalid);
            }
            
            // Show error notification
            HotelSystem.NotificationManager.show('Mohon perbaiki kesalahan pada form', 'error');
        } else {
            // Show loading state
            this.showFormLoading(form);
        }
        
        return isValid;
    },
    
    validateField(field) {
        if (!field.checkValidity()) {
            this.setFieldInvalid(field, field.validationMessage);
            return false;
        }
        
        // Custom validations
        switch (field.type) {
            case 'email':
                return this.validateEmail({ target: field });
            case 'tel':
                return this.validatePhone({ target: field });
            case 'password':
                return this.validatePassword({ target: field });
            default:
                if (field.hasAttribute('required')) {
                    return this.validateRequired({ target: field });
                }
        }
        
        this.setFieldValid(field);
        return true;
    },
    
    validateEmail(event) {
        const input = event.target;
        const value = input.value.trim();
        
        if (value === '' && !input.hasAttribute('required')) {
            this.clearFieldValidation(input);
            return true;
        }
        
        if (value === '' && input.hasAttribute('required')) {
            this.setFieldInvalid(input, 'Email wajib diisi');
            return false;
        }
        
        if (!HotelSystem.config.emailRegex.test(value)) {
            this.setFieldInvalid(input, 'Format email tidak valid');
            return false;
        }
        
        this.setFieldValid(input);
        return true;
    },
    
    validatePhone(event) {
        const input = event.target;
        const value = input.value.trim();
        
        if (value === '' && !input.hasAttribute('required')) {
            this.clearFieldValidation(input);
            return true;
        }
        
        if (value === '' && input.hasAttribute('required')) {
            this.setFieldInvalid(input, 'Nomor telepon wajib diisi');
            return false;
        }
        
        // Remove non-numeric characters for validation
        const cleanValue = value.replace(/\D/g, '');
        
        if (cleanValue.length < 10 || cleanValue.length > 15) {
            this.setFieldInvalid(input, 'Nomor telepon harus 10-15 digit');
            return false;
        }
        
        if (!HotelSystem.config.phoneRegex.test(value)) {
            this.setFieldInvalid(input, 'Format nomor telepon tidak valid (contoh: 08123456789)');
            return false;
        }
        
        this.setFieldValid(input);
        return true;
    },
    
    validatePassword(event) {
        const input = event.target;
        const value = input.value;
        
        if (value === '' && !input.hasAttribute('required')) {
            this.clearFieldValidation(input);
            return true;
        }
        
        if (value === '' && input.hasAttribute('required')) {
            this.setFieldInvalid(input, 'Password wajib diisi');
            return false;
        }
        
        if (value.length < HotelSystem.config.passwordMinLength) {
            this.setFieldInvalid(input, `Password minimal ${HotelSystem.config.passwordMinLength} karakter`);
            return false;
        }
        
        // Check password strength
        const hasUpperCase = /[A-Z]/.test(value);
        const hasLowerCase = /[a-z]/.test(value);
        const hasNumbers = /\d/.test(value);
        const hasSpecialChar = /[!@#$%^&*(),.?":{}|<>]/.test(value);
        
        if (input.hasAttribute('data-strong-password')) {
            if (!(hasUpperCase && hasLowerCase && hasNumbers && hasSpecialChar)) {
                this.setFieldInvalid(input, 'Password harus mengandung huruf besar, kecil, angka, dan simbol');
                return false;
            }
        }
        
        this.setFieldValid(input);
        return true;
    },
    
    validateRequired(event) {
        const input = event.target;
        const value = input.value.trim();
        
        if (value === '') {
            this.setFieldInvalid(input, 'Field ini wajib diisi');
            return false;
        }
        
        this.setFieldValid(input);
        return true;
    },
    
    setFieldValid(field) {
        field.classList.remove('is-invalid');
        field.classList.add('is-valid');
        this.hideFeedback(field);
    },
    
    setFieldInvalid(field, message) {
        field.classList.remove('is-valid');
        field.classList.add('is-invalid');
        this.showFeedback(field, message, 'invalid');
    },
    
    clearFieldValidation(field) {
        field.classList.remove('is-valid', 'is-invalid');
        this.hideFeedback(field);
    },
    
    clearValidationStates(form) {
        const fields = form.querySelectorAll('.is-valid, .is-invalid');
        fields.forEach(field => {
            this.clearFieldValidation(field);
        });
    },
    
    showFeedback(field, message, type) {
        this.hideFeedback(field);
        
        const feedback = document.createElement('div');
        feedback.className = `${type}-feedback`;
        feedback.textContent = message;
        feedback.style.display = 'block';
        
        field.parentNode.appendChild(feedback);
    },
    
    hideFeedback(field) {
        const existingFeedback = field.parentNode.querySelectorAll('.invalid-feedback, .valid-feedback');
        existingFeedback.forEach(fb => fb.remove());
    },
    
    showFormLoading(form) {
        const submitButton = form.querySelector('button[type="submit"], input[type="submit"]');
        if (submitButton) {
            submitButton.disabled = true;
            const originalText = submitButton.textContent;
            submitButton.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Loading...';
            
            // Store original text for restoration
            submitButton.dataset.originalText = originalText;
        }
    },
    
    hideFormLoading(form) {
        const submitButton = form.querySelector('button[type="submit"], input[type="submit"]');
        if (submitButton && submitButton.dataset.originalText) {
            submitButton.disabled = false;
            submitButton.textContent = submitButton.dataset.originalText;
            delete submitButton.dataset.originalText;
        }
    },
    
    debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    },
    
    scrollToElement(element) {
        element.scrollIntoView({
            behavior: 'smooth',
            block: 'center'
        });
    }
};

/**
 * ==========================================================================
 * TABLE MANAGEMENT MODULE
 * ==========================================================================
 */
HotelSystem.TableManager = {
    init() {
        console.log('📊 Table Manager initialized');
        this.setupTableSearch();
        this.setupTableSorting();
        this.setupTableFilters();
        this.setupRowActions();
    },
    
    setupTableSearch() {
        const searchInputs = document.querySelectorAll('[data-table-search]');
        searchInputs.forEach(input => {
            const targetTable = document.querySelector(input.dataset.tableSearch);
            if (targetTable) {
                input.addEventListener('input', this.debounce((event) => {
                    this.searchTable(targetTable, event.target.value);
                }, HotelSystem.config.debounceDelay));
            }
        });
    },
    
    setupTableSorting() {
        const sortableHeaders = document.querySelectorAll('[data-sort]');
        sortableHeaders.forEach(header => {
            header.style.cursor = 'pointer';
            header.addEventListener('click', this.handleSort.bind(this));
            
            // Add sort icon
            if (!header.querySelector('.sort-icon')) {
                const icon = document.createElement('i');
                icon.className = 'fas fa-sort sort-icon ms-2';
                header.appendChild(icon);
            }
        });
    },
    
    setupTableFilters() {
        const filterSelects = document.querySelectorAll('[data-table-filter]');
        filterSelects.forEach(select => {
            const targetTable = document.querySelector(select.dataset.tableFilter);
            if (targetTable) {
                select.addEventListener('change', (event) => {
                    this.filterTable(targetTable, select.dataset.filterColumn, event.target.value);
                });
            }
        });
    },
    
    setupRowActions() {
        // Delete confirmation
        const deleteButtons = document.querySelectorAll('[data-confirm-delete]');
        deleteButtons.forEach(button => {
            button.addEventListener('click', this.handleDeleteConfirmation.bind(this));
        });
        
        // Row selection
        const checkboxes = document.querySelectorAll('table input[type="checkbox"]');
        checkboxes.forEach(checkbox => {
            checkbox.addEventListener('change', this.handleRowSelection.bind(this));
        });
    },
    
    searchTable(table, searchTerm) {
        const tbody = table.querySelector('tbody');
        const rows = tbody.querySelectorAll('tr');
        const term = searchTerm.toLowerCase().trim();
        
        let visibleRows = 0;
        
        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            const isVisible = term === '' || text.includes(term);
            
            row.style.display = isVisible ? '' : 'none';
            if (isVisible) visibleRows++;
        });
        
        // Show/hide "no results" message
        this.toggleNoResultsMessage(table, visibleRows === 0 && term !== '');
        
        // Update row count if exists
        this.updateRowCount(table, visibleRows);
    },
    
    filterTable(table, column, filterValue) {
        const tbody = table.querySelector('tbody');
        const rows = tbody.querySelectorAll('tr');
        const columnIndex = this.getColumnIndex(table, column);
        
        if (columnIndex === -1) return;
        
        let visibleRows = 0;
        
        rows.forEach(row => {
            const cell = row.cells[columnIndex];
            const cellValue = cell ? cell.textContent.trim() : '';
            const isVisible = filterValue === '' || cellValue === filterValue;
            
            row.style.display = isVisible ? '' : 'none';
            if (isVisible) visibleRows++;
        });
        
        this.updateRowCount(table, visibleRows);
    },
    
    handleSort(event) {
        const header = event.currentTarget;
        const table = header.closest('table');
        const tbody = table.querySelector('tbody');
        const columnIndex = Array.from(header.parentNode.children).indexOf(header);
        const currentSort = header.dataset.sortDirection || 'none';
        
        // Clear other sort indicators
        table.querySelectorAll('[data-sort]').forEach(h => {
            if (h !== header) {
                h.dataset.sortDirection = 'none';
                const icon = h.querySelector('.sort-icon');
                if (icon) icon.className = 'fas fa-sort sort-icon ms-2';
            }
        });
        
        // Determine new sort direction
        let newDirection;
        if (currentSort === 'none' || currentSort === 'desc') {
            newDirection = 'asc';
        } else {
            newDirection = 'desc';
        }
        
        header.dataset.sortDirection = newDirection;
        
        // Update sort icon
        const icon = header.querySelector('.sort-icon');
        if (icon) {
            icon.className = `fas fa-sort-${newDirection === 'asc' ? 'up' : 'down'} sort-icon ms-2`;
        }
        
        // Sort rows
        const rows = Array.from(tbody.querySelectorAll('tr'));
        rows.sort((a, b) => {
            const aValue = a.cells[columnIndex].textContent.trim();
            const bValue = b.cells[columnIndex].textContent.trim();
            
            // Try to parse as numbers
            const aNum = parseFloat(aValue);
            const bNum = parseFloat(bValue);
            
            let comparison;
            if (!isNaN(aNum) && !isNaN(bNum)) {
                comparison = aNum - bNum;
            } else {
                comparison = aValue.localeCompare(bValue);
            }
            
            return newDirection === 'asc' ? comparison : -comparison;
        });
        
        // Re-append sorted rows
        rows.forEach(row => tbody.appendChild(row));
    },
    
    handleDeleteConfirmation(event) {
        event.preventDefault();
        
        const button = event.currentTarget;
        const itemName = button.dataset.itemName || 'item ini';
        const deleteUrl = button.href || button.dataset.deleteUrl;
        
        HotelSystem.ModalManager.showConfirmation({
            title: 'Konfirmasi Hapus',
            message: `Apakah Anda yakin ingin menghapus ${itemName}?`,
            confirmText: 'Ya, Hapus',
            cancelText: 'Batal',
            confirmClass: 'btn-danger',
            onConfirm: () => {
                if (deleteUrl) {
                    window.location.href = deleteUrl;
                } else {
                    // If it's a form submission
                    const form = button.closest('form');
                    if (form) {
                        form.submit();
                    }
                }
            }
        });
    },
    
    handleRowSelection(event) {
        const checkbox = event.target;
        const row = checkbox.closest('tr');
        
        if (checkbox.checked) {
            row.classList.add('table-active');
        } else {
            row.classList.remove('table-active');
        }
        
        // Handle "select all" functionality
        if (checkbox.id === 'selectAll') {
            const table = checkbox.closest('table');
            const checkboxes = table.querySelectorAll('tbody input[type="checkbox"]');
            checkboxes.forEach(cb => {
                cb.checked = checkbox.checked;
                this.handleRowSelection({ target: cb });
            });
        }
        
        this.updateBulkActions();
    },
    
    updateBulkActions() {
        const selectedRows = document.querySelectorAll('tbody tr.table-active').length;
        const bulkActions = document.querySelector('.bulk-actions');
        
        if (bulkActions) {
            bulkActions.style.display = selectedRows > 0 ? 'block' : 'none';
            
            const countElement = bulkActions.querySelector('.selected-count');
            if (countElement) {
                countElement.textContent = selectedRows;
            }
        }
    },
    
    getColumnIndex(table, columnName) {
        const headers = table.querySelectorAll('thead th');
        for (let i = 0; i < headers.length; i++) {
            if (headers[i].dataset.column === columnName) {
                return i;
            }
        }
        return -1;
    },
    
    toggleNoResultsMessage(table, show) {
        let message = table.querySelector('.no-results-message');
        
        if (show && !message) {
            message = document.createElement('tr');
            message.className = 'no-results-message';
            message.innerHTML = `<td colspan="100%" class="text-center py-4 text-muted">
                <i class="fas fa-search me-2"></i>Tidak ada data yang ditemukan
            </td>`;
            table.querySelector('tbody').appendChild(message);
        } else if (!show && message) {
            message.remove();
        }
    },
    
    updateRowCount(table, count) {
        const countElement = document.querySelector(`[data-table-count="${table.id}"]`);
        if (countElement) {
            countElement.textContent = count;
        }
    },
    
    debounce(func, wait) {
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
};

/**
 * ==========================================================================
 * DATE PICKER MODULE
 * ==========================================================================
 */
HotelSystem.DatePicker = {
    init() {
        console.log('📅 Date Picker initialized');
        this.setupDateInputs();
        this.setupDateRanges();
        this.setupDateValidation();
    },
    
    setupDateInputs() {
        const dateInputs = document.querySelectorAll('input[type="date"]');
        dateInputs.forEach(input => {
            // Set default min date to today if not specified
            if (!input.min && input.dataset.minDate !== 'none') {
                input.min = this.getCurrentDate();
            }
            
            // Set default max date if specified
            if (input.dataset.maxDate) {
                if (input.dataset.maxDate === 'today') {
                    input.max = this.getCurrentDate();
                } else if (input.dataset.maxDate.startsWith('+')) {
                    const days = parseInt(input.dataset.maxDate.replace('+', ''));
                    input.max = this.addDays(new Date(), days);
                }
            }
            
            // Add change event for validation
            input.addEventListener('change', this.validateDate.bind(this));
        });
    },
    
    setupDateRanges() {
        // Handle check-in/check-out date ranges
        const checkinInputs = document.querySelectorAll('input[data-role="checkin"]');
        const checkoutInputs = document.querySelectorAll('input[data-role="checkout"]');
        
        checkinInputs.forEach(checkin => {
            checkin.addEventListener('change', (event) => {
                const checkout = document.querySelector('input[data-role="checkout"]');
                if (checkout) {
                    // Set checkout min date to checkin date + 1 day
                    const checkinDate = new Date(event.target.value);
                    const minCheckout = this.addDays(checkinDate, 1);
                    checkout.min = this.formatDate(minCheckout);
                    
                    // Clear checkout if it's before new min date
                    if (checkout.value && new Date(checkout.value) <= checkinDate) {
                        checkout.value = '';
                    }
                }
            });
        });
        
        checkoutInputs.forEach(checkout => {
            checkout.addEventListener('change', (event) => {
                const checkin = document.querySelector('input[data-role="checkin"]');
                if (checkin && checkin.value) {
                    const checkinDate = new Date(checkin.value);
                    const checkoutDate = new Date(event.target.value);
                    
                    if (checkoutDate <= checkinDate) {
                        this.showDateError(checkout, 'Tanggal check-out harus setelah check-in');
                        checkout.value = '';
                    } else {
                        this.clearDateError(checkout);
                        this.calculateNights();
                    }
                }
            });
        });
    },
    
    setupDateValidation() {
        const dateInputs = document.querySelectorAll('input[type="date"]');
        dateInputs.forEach(input => {
            input.addEventListener('blur', this.validateDate.bind(this));
        });
    },
    
    validateDate(event) {
        const input = event.target;
        const value = input.value;
        
        if (!value && input.hasAttribute('required')) {
            this.showDateError(input, 'Tanggal wajib diisi');
            return false;
        }
        
        if (value) {
            const selectedDate = new Date(value);
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            
            // Check if date is in the past (unless explicitly allowed)
            if (!input.dataset.allowPast && selectedDate < today) {
                this.showDateError(input, 'Tanggal tidak boleh di masa lalu');
                return false;
            }
            
            // Check min/max dates
            if (input.min && selectedDate < new Date(input.min)) {
                this.showDateError(input, 'Tanggal terlalu awal');
                return false;
            }
            
            if (input.max && selectedDate > new Date(input.max)) {
                this.showDateError(input, 'Tanggal terlalu akhir');
                return false;
            }
        }
        
        this.clearDateError(input);
        return true;
    },
    
    calculateNights() {
        const checkin = document.querySelector('input[data-role="checkin"]');
        const checkout = document.querySelector('input[data-role="checkout"]');
        const nightsDisplay = document.querySelector('[data-nights-display]');
        
        if (checkin && checkout && checkin.value && checkout.value && nightsDisplay) {
            const checkinDate = new Date(checkin.value);
            const checkoutDate = new Date(checkout.value);
            const nights = Math.ceil((checkoutDate - checkinDate) / (1000 * 60 * 60 * 24));
            
            if (nights > 0) {
                nightsDisplay.textContent = `${nights} malam`;
                
                // Trigger custom event for price calculation
                const event = new CustomEvent('nightsCalculated', {
                    detail: { nights: nights }
                });
                document.dispatchEvent(event);
            }
        }
    },
    
    showDateError(input, message) {
        input.classList.add('is-invalid');
        
        // Remove existing error
        this.clearDateError(input);
        
        // Add error message
        const error = document.createElement('div');
        error.className = 'invalid-feedback';
        error.textContent = message;
        input.parentNode.appendChild(error);
    },
    
    clearDateError(input) {
        input.classList.remove('is-invalid');
        const existingError = input.parentNode.querySelector('.invalid-feedback');
        if (existingError) {
            existingError.remove();
        }
    },
    
    getCurrentDate() {
        return new Date().toISOString().split('T')[0];
    },
    
    formatDate(date) {
        return date.toISOString().split('T')[0];
    },
    
    addDays(date, days) {
        const result = new Date(date);
        result.setDate(result.getDate() + days);
        return result;
    }
};

/**
 * ==========================================================================
 * NAVBAR MANAGEMENT MODULE
 * ==========================================================================
 */
HotelSystem.NavbarManager = {
    init() {
        console.log('🧭 Navbar Manager initialized');
        this.setupResponsiveMenu();
        this.setupScrollBehavior();
        this.setupDropdowns();
        this.setupActiveStates();
    },
    
    setupResponsiveMenu() {
        const toggler = HotelSystem.elements.navbarToggler;
        const collapse = HotelSystem.elements.navbarCollapse;
        
        if (toggler && collapse) {
            toggler.addEventListener('click', this.toggleMenu.bind(this));
            
            // Close menu when clicking outside
            document.addEventListener('click', (event) => {
                if (!HotelSystem.elements.navbar.contains(event.target) && HotelSystem.state.isMenuOpen) {
                    this.closeMenu();
                }
            });
            
            // Close menu on escape key
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && HotelSystem.state.isMenuOpen) {
                    this.closeMenu();
                }
            });
            
            // Close menu when clicking nav links (mobile)
            const navLinks = collapse.querySelectorAll('.nav-link');
            navLinks.forEach(link => {
                link.addEventListener('click', () => {
                    if (window.innerWidth < 992) {
                        this.closeMenu();
                    }
                });
            });
        }
    },
    
    setupScrollBehavior() {
        let lastScrollTop = 0;
        const navbar = HotelSystem.elements.navbar;
        
        if (navbar && navbar.classList.contains('navbar-hide-on-scroll')) {
            window.addEventListener('scroll', this.debounce(() => {
                const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
                
                if (scrollTop > lastScrollTop && scrollTop > 100) {
                    // Scrolling down
                    navbar.style.transform = 'translateY(-100%)';
                } else {
                    // Scrolling up
                    navbar.style.transform = 'translateY(0)';
                }
                
                lastScrollTop = scrollTop;
            }, 100));
        }
        
        // Add background on scroll
        if (navbar && navbar.classList.contains('navbar-transparent')) {
            window.addEventListener('scroll', this.debounce(() => {
                const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
                
                if (scrollTop > 50) {
                    navbar.classList.add('navbar-scrolled');
                } else {
                    navbar.classList.remove('navbar-scrolled');
                }
            }, 100));
        }
    },
    
    setupDropdowns() {
        const dropdownToggles = document.querySelectorAll('.dropdown-toggle');
        
        dropdownToggles.forEach(toggle => {
            const dropdown = toggle.nextElementSibling;
            
            if (dropdown && dropdown.classList.contains('dropdown-menu')) {
                // Handle hover on desktop
                if (window.innerWidth >= 992) {
                    const dropdownContainer = toggle.closest('.dropdown');
                    
                    dropdownContainer.addEventListener('mouseenter', () => {
                        dropdown.classList.add('show');
                    });
                    
                    dropdownContainer.addEventListener('mouseleave', () => {
                        dropdown.classList.remove('show');
                    });
                }
                
                // Handle click
                toggle.addEventListener('click', (event) => {
                    event.preventDefault();
                    this.toggleDropdown(dropdown);
                });
            }
        });
        
        // Close dropdowns when clicking outside
        document.addEventListener('click', (event) => {
            if (!event.target.closest('.dropdown')) {
                this.closeAllDropdowns();
            }
        });
    },
    
    setupActiveStates() {
        const currentPath = window.location.pathname;
        const navLinks = document.querySelectorAll('.nav-link');
        
        navLinks.forEach(link => {
            const linkPath = new URL(link.href, window.location.origin).pathname;
            
            if (currentPath === linkPath) {
                link.classList.add('active');
            }
        });
    },
    
    toggleMenu() {
        const collapse = HotelSystem.elements.navbarCollapse;
        const toggler = HotelSystem.elements.navbarToggler;
        
        if (collapse.classList.contains('show')) {
            this.closeMenu();
        } else {
            this.openMenu();
        }
    },
    
    openMenu() {
        const collapse = HotelSystem.elements.navbarCollapse;
        const toggler = HotelSystem.elements.navbarToggler;
        
        collapse.classList.add('show');
        toggler.setAttribute('aria-expanded', 'true');
        HotelSystem.state.isMenuOpen = true;
        
        // Add animation class
        collapse.style.maxHeight = collapse.scrollHeight + 'px';
    },
    
    closeMenu() {
        const collapse = HotelSystem.elements.navbarCollapse;
        const toggler = HotelSystem.elements.navbarToggler;
        
        collapse.classList.remove('show');
        toggler.setAttribute('aria-expanded', 'false');
        HotelSystem.state.isMenuOpen = false;
        
        // Add animation
        collapse.style.maxHeight = '0';
    },
    
    toggleDropdown(dropdown) {
        const isOpen = dropdown.classList.contains('show');
        
        // Close all other dropdowns
        this.closeAllDropdowns();
        
        if (!isOpen) {
            dropdown.classList.add('show');
        }
    },
    
    closeAllDropdowns() {
        const openDropdowns = document.querySelectorAll('.dropdown-menu.show');
        openDropdowns.forEach(dropdown => {
            dropdown.classList.remove('show');
        });
    },
    
    debounce(func, wait) {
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
};

/**
 * ==========================================================================
 * MODAL MANAGEMENT MODULE
 * ==========================================================================
 */
HotelSystem.ModalManager = {
    init() {
        console.log('📱 Modal Manager initialized');
        this.setupModalEvents();
        this.setupConfirmationModal();
    },
    
    setupModalEvents() {
        // Handle modal triggers
        const modalTriggers = document.querySelectorAll('[data-modal-target]');
        modalTriggers.forEach(trigger => {
            trigger.addEventListener('click', (event) => {
                event.preventDefault();
                const targetModal = document.querySelector(trigger.dataset.modalTarget);
                if (targetModal) {
                    this.showModal(targetModal);
                }
            });
        });
        
        // Handle modal close buttons
        const closeButtons = document.querySelectorAll('[data-modal-close]');
        closeButtons.forEach(button => {
            button.addEventListener('click', this.closeActiveModal.bind(this));
        });
        
        // Close modal on backdrop click
        document.addEventListener('click', (event) => {
            if (event.target.classList.contains('modal')) {
                this.closeModal(event.target);
            }
        });
        
        // Close modal on escape key
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && HotelSystem.state.activeModals.length > 0) {
                this.closeActiveModal();
            }
        });
    },
    
    setupConfirmationModal() {
        // Create confirmation modal if it doesn't exist
        if (!document.getElementById('confirmationModal')) {
            const modal = this.createConfirmationModal();
            document.body.appendChild(modal);
        }
    },
    
    createConfirmationModal() {
        const modal = document.createElement('div');
        modal.id = 'confirmationModal';
        modal.className = 'modal fade';
        modal.innerHTML = `
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Konfirmasi</h5>
                        <button type="button" class="btn-close" data-modal-close></button>
                    </div>
                    <div class="modal-body">
                        <p class="confirmation-message">Apakah Anda yakin?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                        <button type="button" class="btn btn-primary confirmation-confirm">Ya</button>
                    </div>
                </div>
            </div>
        `;
        
        return modal;
    },
    
    showModal(modal) {
        modal.style.display = 'block';
        modal.classList.add('show');
        document.body.classList.add('modal-open');
        
        // Add to active modals stack
        HotelSystem.state.activeModals.push(modal);
        
        // Focus on modal
        modal.focus();
        
        // Trigger shown event
        const event = new CustomEvent('modal.shown', { detail: { modal } });
        modal.dispatchEvent(event);
    },
    
    closeModal(modal) {
        modal.style.display = 'none';
        modal.classList.remove('show');
        
        // Remove from active modals stack
        const index = HotelSystem.state.activeModals.indexOf(modal);
        if (index > -1) {
            HotelSystem.state.activeModals.splice(index, 1);
        }
        
        // Remove modal-open class if no active modals
        if (HotelSystem.state.activeModals.length === 0) {
            document.body.classList.remove('modal-open');
        }
        
        // Trigger hidden event
        const event = new CustomEvent('modal.hidden', { detail: { modal } });
        modal.dispatchEvent(event);
    },
    
    closeActiveModal() {
        if (HotelSystem.state.activeModals.length > 0) {
            const activeModal = HotelSystem.state.activeModals[HotelSystem.state.activeModals.length - 1];
            this.closeModal(activeModal);
        }
    },
    
    showConfirmation(options = {}) {
        const modal = document.getElementById('confirmationModal');
        const titleElement = modal.querySelector('.modal-title');
        const messageElement = modal.querySelector('.confirmation-message');
        const confirmButton = modal.querySelector('.confirmation-confirm');
        const cancelButton = modal.querySelector('[data-modal-close]');
        
        // Set content
        titleElement.textContent = options.title || 'Konfirmasi';
        messageElement.textContent = options.message || 'Apakah Anda yakin?';
        confirmButton.textContent = options.confirmText || 'Ya';
        cancelButton.textContent = options.cancelText || 'Batal';
        
        // Set button classes
        confirmButton.className = `btn ${options.confirmClass || 'btn-primary'}`;
        
        // Set up event handlers
        const handleConfirm = () => {
            if (options.onConfirm) {
                options.onConfirm();
            }
            this.closeModal(modal);
            cleanup();
        };
        
        const handleCancel = () => {
            if (options.onCancel) {
                options.onCancel();
            }
            this.closeModal(modal);
            cleanup();
        };
        
        const cleanup = () => {
            confirmButton.removeEventListener('click', handleConfirm);
            cancelButton.removeEventListener('click', handleCancel);
        };
        
        confirmButton.addEventListener('click', handleConfirm);
        cancelButton.addEventListener('click', handleCancel);
        
        // Show modal
        this.showModal(modal);
        
        // Focus on appropriate button
        if (options.focusCancel) {
            cancelButton.focus();
        } else {
            confirmButton.focus();
        }
    }
};

/**
 * ==========================================================================
 * NOTIFICATION MANAGEMENT MODULE
 * ==========================================================================
 */
HotelSystem.NotificationManager = {
    init() {
        console.log('🔔 Notification Manager initialized');
        this.createContainer();
        this.setupAutoHide();
    },
    
    createContainer() {
        if (!document.getElementById('notificationContainer')) {
            const container = document.createElement('div');
            container.id = 'notificationContainer';
            container.className = 'notification-container';
            container.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 1060;
                max-width: 400px;
            `;
            document.body.appendChild(container);
        }
    },
    
    show(message, type = 'info', duration = 5000) {
        const notification = this.createNotification(message, type);
        const container = document.getElementById('notificationContainer');
        
        container.appendChild(notification);
        
        // Animate in
        setTimeout(() => {
            notification.classList.add('show');
        }, 10);
        
        // Auto hide
        if (duration > 0) {
            setTimeout(() => {
                this.hide(notification);
            }, duration);
        }
        
        return notification;
    },
    
    createNotification(message, type) {
        const notification = document.createElement('div');
        notification.className = `alert alert-${type} alert-dismissible notification-item`;
        notification.style.cssText = `
            margin-bottom: 10px;
            opacity: 0;
            transform: translateX(100%);
            transition: all 0.3s ease;
        `;
        
        const icons = {
            success: 'fas fa-check-circle',
            error: 'fas fa-exclamation-circle',
            warning: 'fas fa-exclamation-triangle',
            info: 'fas fa-info-circle'
        };
        
        notification.innerHTML = `
            <i class="${icons[type] || icons.info} me-2"></i>
            ${message}
            <button type="button" class="btn-close" aria-label="Close"></button>
        `;
        
        // Add close event
        const closeButton = notification.querySelector('.btn-close');
        closeButton.addEventListener('click', () => {
            this.hide(notification);
        });
        
        // Add show class for animation
        notification.classList.add('show');
        
        return notification;
    },
    
    hide(notification) {
        notification.style.opacity = '0';
        notification.style.transform = 'translateX(100%)';
        
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
        }, 300);
    },
    
    setupAutoHide() {
        // Hide notifications on page unload
        window.addEventListener('beforeunload', () => {
            const notifications = document.querySelectorAll('.notification-item');
            notifications.forEach(notification => {
                this.hide(notification);
            });
        });
    },
    
    success(message, duration = 5000) {
        return this.show(message, 'success', duration);
    },
    
    error(message, duration = 7000) {
        return this.show(message, 'danger', duration);
    },
    
    warning(message, duration = 6000) {
        return this.show(message, 'warning', duration);
    },
    
    info(message, duration = 5000) {
        return this.show(message, 'info', duration);
    }
};

/**
 * ==========================================================================
 * UTILITY FUNCTIONS MODULE
 * ==========================================================================
 */
HotelSystem.Utils = {
    init() {
        console.log('🛠️ Utils initialized');
        this.setupLoadingStates();
        this.setupTooltips();
        this.setupSmoothScroll();
        this.setupBackToTop();
    },
    
    setupLoadingStates() {
        // Show loading on form submissions
        document.addEventListener('submit', (event) => {
            const form = event.target;
            if (form.tagName === 'FORM' && !event.defaultPrevented) {
                this.showLoading();
            }
        });
        
        // Show loading on navigation
        document.addEventListener('click', (event) => {
            const link = event.target.closest('a');
            if (link && link.href && !link.href.includes('#') && 
                !link.hasAttribute('target') && !link.hasAttribute('download')) {
                this.showLoading();
            }
        });
    },
    
    setupTooltips() {
        // Simple tooltip implementation
        const tooltipElements = document.querySelectorAll('[data-tooltip]');
        tooltipElements.forEach(element => {
            element.addEventListener('mouseenter', this.showTooltip.bind(this));
            element.addEventListener('mouseleave', this.hideTooltip.bind(this));
        });
    },
    
    setupSmoothScroll() {
        // Smooth scroll for anchor links
        document.addEventListener('click', (event) => {
            const link = event.target.closest('a[href^="#"]');
            if (link) {
                event.preventDefault();
                const targetId = link.getAttribute('href').substring(1);
                const targetElement = document.getElementById(targetId);
                
                if (targetElement) {
                    targetElement.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            }
        });
    },
    
    setupBackToTop() {
        // Create back to top button
        const backToTop = document.createElement('button');
        backToTop.className = 'btn btn-primary back-to-top';
        backToTop.innerHTML = '<i class="fas fa-arrow-up"></i>';
        backToTop.style.cssText = `
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1000;
            display: none;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            border: none;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            transition: all 0.3s ease;
        `;
        
        document.body.appendChild(backToTop);
        
        // Show/hide on scroll
        window.addEventListener('scroll', () => {
            if (window.pageYOffset > 300) {
                backToTop.style.display = 'block';
            } else {
                backToTop.style.display = 'none';
            }
        });
        
        // Scroll to top on click
        backToTop.addEventListener('click', () => {
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        });
    },
    
    showLoading() {
        if (!document.getElementById('globalLoading')) {
            const loading = document.createElement('div');
            loading.id = 'globalLoading';
            loading.className = 'global-loading';
            loading.style.cssText = `
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: rgba(255, 255, 255, 0.9);
                display: flex;
                align-items: center;
                justify-content: center;
                z-index: 9999;
                backdrop-filter: blur(2px);
            `;
            
            loading.innerHTML = `
                <div class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div class="mt-2">Memuat...</div>
                </div>
            `;
            
            document.body.appendChild(loading);
        }
    },
    
    hideLoading() {
        const loading = document.getElementById('globalLoading');
        if (loading) {
            loading.remove();
        }
    },
    
    showTooltip(event) {
        const element = event.target;
        const text = element.dataset.tooltip;
        
        if (!text) return;
        
        const tooltip = document.createElement('div');
        tooltip.className = 'custom-tooltip';
        tooltip.textContent = text;
        tooltip.style.cssText = `
            position: absolute;
            background: rgba(0, 0, 0, 0.8);
            color: white;
            padding: 8px 12px;
            border-radius: 4px;
            font-size: 12px;
            white-space: nowrap;
            z-index: 1070;
            pointer-events: none;
        `;
        
        document.body.appendChild(tooltip);
        
        const rect = element.getBoundingClientRect();
        tooltip.style.left = (rect.left + rect.width / 2 - tooltip.offsetWidth / 2) + 'px';
        tooltip.style.top = (rect.top - tooltip.offsetHeight - 8) + 'px';
        
        element._tooltip = tooltip;
    },
    
    hideTooltip(event) {
        const element = event.target;
        if (element._tooltip) {
            element._tooltip.remove();
            delete element._tooltip;
        }
    },
    
    formatCurrency(amount, currency = 'IDR') {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: currency,
            minimumFractionDigits: 0
        }).format(amount);
    },
    
    formatDate(date, format = 'long') {
        const options = format === 'long' 
            ? { year: 'numeric', month: 'long', day: 'numeric' }
            : { year: 'numeric', month: 'short', day: 'numeric' };
            
        return new Intl.DateTimeFormat('id-ID', options).format(new Date(date));
    },
    
    sanitizeHTML(str) {
        const temp = document.createElement('div');
        temp.textContent = str;
        return temp.innerHTML;
    },
    
    copyToClipboard(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        } else {
            // Fallback for older browsers
            const textArea = document.createElement('textarea');
            textArea.value = text;
            textArea.style.position = 'absolute';
            textArea.style.left = '-999999px';
            
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();
            
            return new Promise((resolve, reject) => {
                if (document.execCommand('copy')) {
                    resolve();
                } else {
                    reject();
                }
                textArea.remove();
            });
        }
    }
};

/**
 * ==========================================================================
 * GLOBAL EVENT SETUP
 * ==========================================================================
 */
HotelSystem.setupGlobalEvents = function() {
    // Handle AJAX form submissions
    document.addEventListener('submit', function(event) {
        const form = event.target;
        if (form.hasAttribute('data-ajax')) {
            event.preventDefault();
            HotelSystem.handleAjaxForm(form);
        }
    });
    
    // Handle dynamic content loading
    document.addEventListener('click', function(event) {
        const trigger = event.target.closest('[data-load-content]');
        if (trigger) {
            event.preventDefault();
            HotelSystem.loadDynamicContent(trigger);
        }
    });
    
    // Handle window resize
    let resizeTimeout;
    window.addEventListener('resize', function() {
        clearTimeout(resizeTimeout);
        resizeTimeout = setTimeout(() => {
            HotelSystem.handleResize();
        }, 250);
    });
    
    // Handle page visibility changes
    document.addEventListener('visibilitychange', function() {
        if (document.hidden) {
            HotelSystem.handlePageHidden();
        } else {
            HotelSystem.handlePageVisible();
        }
    });
    
    // Handle before page unload
    window.addEventListener('beforeunload', function(event) {
        HotelSystem.handlePageUnload(event);
    });
};

HotelSystem.handleAjaxForm = function(form) {
    const formData = new FormData(form);
    const url = form.action || window.location.href;
    const method = form.method || 'POST';
    
    HotelSystem.FormValidator.showFormLoading(form);
    
    fetch(url, {
        method: method,
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        HotelSystem.FormValidator.hideFormLoading(form);
        
        if (data.success) {
            HotelSystem.NotificationManager.success(data.message || 'Berhasil!');
            
            if (data.redirect) {
                setTimeout(() => {
                    window.location.href = data.redirect;
                }, 1000);
            }
        } else {
            HotelSystem.NotificationManager.error(data.message || 'Terjadi kesalahan!');
        }
    })
    .catch(error => {
        HotelSystem.FormValidator.hideFormLoading(form);
        HotelSystem.NotificationManager.error('Terjadi kesalahan jaringan!');
        console.error('Ajax form error:', error);
    });
};

HotelSystem.loadDynamicContent = function(trigger) {
    const url = trigger.dataset.loadContent;
    const target = document.querySelector(trigger.dataset.target);
    
    if (!target) return;
    
    target.innerHTML = '<div class="text-center p-4"><i class="fas fa-spinner fa-spin"></i> Memuat...</div>';
    
    fetch(url)
    .then(response => response.text())
    .then(html => {
        target.innerHTML = html;
        
        // Re-initialize components in loaded content
        HotelSystem.FormValidator.setupRealTimeValidation();
        HotelSystem.TableManager.setupRowActions();
    })
    .catch(error => {
        target.innerHTML = '<div class="alert alert-danger">Gagal memuat konten</div>';
        console.error('Dynamic content loading error:', error);
    });
};

HotelSystem.handleResize = function() {
    // Update table responsiveness
    const tables = document.querySelectorAll('table');
    tables.forEach(table => {
        const wrapper = table.closest('.table-responsive');
        if (wrapper) {
            if (window.innerWidth < 768) {
                wrapper.style.overflowX = 'auto';
            } else {
                wrapper.style.overflowX = 'visible';
            }
        }
    });
    
    // Update navbar behavior
    if (window.innerWidth >= 992 && HotelSystem.state.isMenuOpen) {
        HotelSystem.NavbarManager.closeMenu();
    }
};

HotelSystem.handlePageHidden = function() {
    // Pause any running animations or timers
    console.log('Page hidden - pausing activities');
};

HotelSystem.handlePageVisible = function() {
    // Resume activities when page becomes visible
    console.log('Page visible - resuming activities');
};

HotelSystem.handlePageUnload = function(event) {
    // Check for unsaved changes
    const forms = document.querySelectorAll('form[data-warn-unsaved]');
    const hasUnsavedChanges = Array.from(forms).some(form => {
        const formData = new FormData(form);
        return Array.from(formData.values()).some(value => value.trim() !== '');
    });
    
    if (hasUnsavedChanges) {
        event.preventDefault();
        event.returnValue = 'Anda memiliki perubahan yang belum disimpan. Yakin ingin meninggalkan halaman?';
        return event.returnValue;
    }
};

/**
 * ==========================================================================
 * EXPOSE GLOBAL API
 * ==========================================================================
 */
window.HotelSystem = HotelSystem;

// Expose commonly used functions globally
window.showNotification = HotelSystem.NotificationManager.show.bind(HotelSystem.NotificationManager);
window.showConfirmation = HotelSystem.ModalManager.showConfirmation.bind(HotelSystem.ModalManager);
window.formatCurrency = HotelSystem.Utils.formatCurrency;
window.formatDate = HotelSystem.Utils.formatDate;

console.log('🎉 Hotel Reservation System JavaScript loaded successfully!');
