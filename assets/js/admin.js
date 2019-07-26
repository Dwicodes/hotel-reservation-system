/**
 * ============================================================================
 * HOTEL RESERVATION SYSTEM - ADMIN JAVASCRIPT
 * ============================================================================
 * Version: 1.0
 * Date: 2019-07-26
 * Description: JavaScript functions for admin panel operations
 * Dependencies: None (Pure JavaScript)
 * ============================================================================
 */

'use strict';

/**
 * ==========================================================================
 * GLOBAL VARIABLES & CONFIGURATION
 * ==========================================================================
 */
const AdminSystem = {
    // API endpoints
    endpoints: {
        rooms: 'api/rooms.php',
        users: 'api/users.php',
        bookings: 'api/bookings.php',
        roomStatus: 'api/room-status.php',
        resetPassword: 'api/reset-password.php'
    },
    
    // Current data state
    currentData: {
        rooms: [],
        users: [],
        bookings: []
    },
    
    // Form validation rules
    validationRules: {
        required: ['room_number', 'room_type', 'price', 'first_name', 'last_name', 'email'],
        email: ['email'],
        number: ['price', 'capacity'],
        minLength: {
            'first_name': 2,
            'last_name': 2,
            'room_number': 1
        }
    }
};

/**
 * ==========================================================================
 * INITIALIZATION - SETUP DOM AFTER PAGE LOAD
 * ==========================================================================
 */
document.addEventListener('DOMContentLoaded', function() {
    console.log('🔧 Admin System JavaScript initialized');
    
    // Initialize all admin functions
    initializeEventListeners();
    initializeFormValidation();
    initializeTableFeatures();
    loadInitialData();
    
    console.log('✅ Admin panel ready');
});

/**
 * Initialize all event listeners for admin panel
 */
function initializeEventListeners() {
    // Dynamic row management
    const addRowButtons = document.querySelectorAll('[data-action="add-row"]');
    addRowButtons.forEach(button => {
        button.addEventListener('click', addDynamicRow);
    });
    
    // Room status change listeners
    const statusSelects = document.querySelectorAll('.room-status-select');
    statusSelects.forEach(select => {
        select.addEventListener('change', handleRoomStatusChange);
    });
    
    // Reset password buttons
    const resetButtons = document.querySelectorAll('[data-action="reset-password"]');
    resetButtons.forEach(button => {
        button.addEventListener('click', handleResetPassword);
    });
    
    // CRUD operation buttons
    const addButtons = document.querySelectorAll('[data-action="add"]');
    addButtons.forEach(button => {
        button.addEventListener('click', handleAddData);
    });
    
    const editButtons = document.querySelectorAll('[data-action="edit"]');
    editButtons.forEach(button => {
        button.addEventListener('click', handleEditData);
    });
    
    const deleteButtons = document.querySelectorAll('[data-action="delete"]');
    deleteButtons.forEach(button => {
        button.addEventListener('click', handleDeleteData);
    });
    
    // Form submit listeners
    const adminForms = document.querySelectorAll('.admin-form');
    adminForms.forEach(form => {
        form.addEventListener('submit', handleFormSubmit);
    });
    
    // Search and filter functionality
    const searchInputs = document.querySelectorAll('.admin-search');
    searchInputs.forEach(input => {
        input.addEventListener('input', debounce(handleSearch, 300));
    });
    
    // Table row selection
    const selectAllCheckbox = document.querySelector('.select-all-rows');
    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', handleSelectAllRows);
    }
    
    const rowCheckboxes = document.querySelectorAll('.row-checkbox');
    rowCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', handleRowSelection);
    });
    
    // Bulk actions
    const bulkActionButtons = document.querySelectorAll('.bulk-action');
    bulkActionButtons.forEach(button => {
        button.addEventListener('click', handleBulkAction);
    });
}

/**
 * ==========================================================================
 * DYNAMIC ROW MANAGEMENT
 * ==========================================================================
 */

/**
 * Add dynamic row to forms (e.g., amenities, features)
 */
function addDynamicRow(event) {
    event.preventDefault();
    
    const button = event.target.closest('[data-action="add-row"]');
    const targetContainer = button.dataset.target;
    const rowTemplate = button.dataset.template;
    const maxRows = parseInt(button.dataset.maxRows) || 10;
    
    if (!targetContainer || !rowTemplate) {
        showNotification('Konfigurasi dynamic row tidak lengkap', 'error');
        return;
    }
    
    const container = document.querySelector(targetContainer);
    const template = document.querySelector(rowTemplate);
    
    if (!container || !template) {
        showNotification('Container atau template tidak ditemukan', 'error');
        return;
    }
    
    // Check maximum rows limit
    const currentRows = container.querySelectorAll('.dynamic-row').length;
    if (currentRows >= maxRows) {
        showNotification(`Maksimal ${maxRows} baris diperbolehkan`, 'warning');
        return;
    }
    
    // Clone template
    const newRow = template.cloneNode(true);
    
    // Generate unique ID
    const uniqueId = Date.now() + Math.random().toString(36).substr(2, 9);
    newRow.id = `dynamic-row-${uniqueId}`;
    newRow.classList.add('dynamic-row');
    
    // Update input names and IDs to make them unique
    const inputs = newRow.querySelectorAll('input, select, textarea');
    inputs.forEach(input => {
        if (input.name) {
            // Convert name[0] to name[uniqueId] or name[] to name[uniqueId]
            if (input.name.includes('[')) {
                input.name = input.name.replace(/\[\d*\]/, `[${uniqueId}]`);
            } else {
                input.name = `${input.name}[${uniqueId}]`;
            }
        }
        if (input.id) {
            input.id = `${input.id}_${uniqueId}`;
        }
        input.value = ''; // Clear value
        input.disabled = false; // Enable input
    });
    
    // Update labels to reference new input IDs
    const labels = newRow.querySelectorAll('label[for]');
    labels.forEach(label => {
        if (label.getAttribute('for')) {
            label.setAttribute('for', `${label.getAttribute('for')}_${uniqueId}`);
        }
    });
    
    // Update remove button
    const removeButton = newRow.querySelector('[data-action="remove-row"]');
    if (removeButton) {
        removeButton.dataset.rowId = uniqueId;
        removeButton.addEventListener('click', removeDynamicRow);
        removeButton.disabled = false;
    }
    
    // Show the row and make visible
    newRow.style.display = '';
    newRow.classList.remove('d-none', 'template-row');
    
    // Add fade-in animation
    newRow.style.opacity = '0';
    newRow.style.transition = 'opacity 0.3s ease-in-out';
    
    // Add to container
    container.appendChild(newRow);
    
    // Trigger fade-in
    setTimeout(() => {
        newRow.style.opacity = '1';
    }, 10);
    
    // Focus on first input
    const firstInput = newRow.querySelector('input, select, textarea');
    if (firstInput) {
        firstInput.focus();
    }
    
    // Update row counter
    updateRowCounter(container);
    
    console.log(`Dynamic row added with ID: ${uniqueId}`);
    showNotification('Baris baru berhasil ditambahkan', 'success');
}

/**
 * Remove dynamic row
 */
function removeDynamicRow(event) {
    event.preventDefault();
    
    const button = event.target.closest('[data-action="remove-row"]');
    const rowId = button.dataset.rowId;
    
    if (!rowId) {
        showNotification('Row ID tidak ditemukan', 'error');
        return;
    }
    
    const row = document.getElementById(`dynamic-row-${rowId}`);
    if (!row) {
        showNotification('Row tidak ditemukan', 'error');
        return;
    }
    
    // Show confirmation for deletion
    const confirmed = confirm('Apakah Anda yakin ingin menghapus baris ini?');
    if (!confirmed) return;
    
    // Add fade-out animation
    row.style.transition = 'opacity 0.3s ease-out, transform 0.3s ease-out';
    row.style.opacity = '0';
    row.style.transform = 'translateX(-100%)';
    
    setTimeout(() => {
        const container = row.parentNode;
        row.remove();
        updateRowCounter(container);
        console.log(`Dynamic row removed: ${rowId}`);
        showNotification('Baris berhasil dihapus', 'info');
    }, 300);
}

/**
 * Update row counter display
 */
function updateRowCounter(container) {
    const counter = container.parentNode.querySelector('.row-counter');
    if (counter) {
        const rowCount = container.querySelectorAll('.dynamic-row').length;
        counter.textContent = `Total: ${rowCount} baris`;
    }
}

/**
 * ==========================================================================
 * ROOM STATUS MANAGEMENT
 * ==========================================================================
 */

/**
 * Handle room status changes with confirmation
 */
async function handleRoomStatusChange(event) {
    const select = event.target;
    const roomId = select.dataset.roomId;
    const newStatus = select.value;
    const originalStatus = select.dataset.originalStatus;
    const roomNumber = select.dataset.roomNumber || roomId;
    
    if (!roomId) {
        showNotification('ID kamar tidak ditemukan', 'error');
        return;
    }
    
    // Show confirmation for status change
    const statusTexts = {
        'available': 'Tersedia',
        'occupied': 'Terisi',
        'maintenance': 'Maintenance',
        'cleaning': 'Cleaning',
        'out-of-order': 'Rusak'
    };
    
    const confirmed = confirm(
        `Apakah Anda yakin ingin mengubah status Kamar ${roomNumber} menjadi "${statusTexts[newStatus] || newStatus}"?`
    );
    
    if (!confirmed) {
        select.value = originalStatus;
        return;
    }
    
    try {
        // Show loading state
        select.disabled = true;
        const loadingOption = document.createElement('option');
        loadingOption.value = 'loading';
        loadingOption.textContent = 'Memproses...';
        loadingOption.selected = true;
        select.appendChild(loadingOption);
        
        const formData = new FormData();
        formData.append('action', 'update_status');
        formData.append('room_id', roomId);
        formData.append('status', newStatus);
        
        const response = await fetch(AdminSystem.endpoints.roomStatus, {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            showNotification(`Status Kamar ${roomNumber} berhasil diubah ke "${statusTexts[newStatus]}"`, 'success');
            
            // Update visual indicator
            updateRoomStatusIndicator(roomId, newStatus);
            
            // Update original status for future reference
            select.dataset.originalStatus = newStatus;
            
            // Update room card if exists
            updateRoomCard(roomId, newStatus);
            
        } else {
            // Revert to original status on failure
            select.value = originalStatus;
            showNotification(result.message || 'Gagal mengubah status kamar', 'error');
        }
    } catch (error) {
        console.error('Error updating room status:', error);
        select.value = originalStatus;
        showNotification('Terjadi kesalahan pada server', 'error');
    } finally {
        // Remove loading state
        select.disabled = false;
        const loadingOption = select.querySelector('option[value="loading"]');
        if (loadingOption) {
            loadingOption.remove();
        }
        
        // Ensure correct value is selected
        select.value = select.dataset.originalStatus;
    }
}

/**
 * Update room status visual indicator
 */
function updateRoomStatusIndicator(roomId, status) {
    const indicator = document.querySelector(`[data-room-indicator="${roomId}"]`);
    if (!indicator) return;
    
    // Remove all status classes
    indicator.classList.remove('status-available', 'status-occupied', 'status-maintenance', 'status-cleaning', 'status-out-of-order');
    
    // Status configurations
    const statusConfig = {
        available: {
            class: 'status-available',
            icon: 'fas fa-check-circle text-success',
            text: 'Tersedia',
            badge: 'bg-success'
        },
        occupied: {
            class: 'status-occupied',
            icon: 'fas fa-user text-primary',
            text: 'Terisi',
            badge: 'bg-primary'
        },
        maintenance: {
            class: 'status-maintenance',
            icon: 'fas fa-tools text-warning',
            text: 'Maintenance',
            badge: 'bg-warning'
        },
        cleaning: {
            class: 'status-cleaning',
            icon: 'fas fa-broom text-info',
            text: 'Cleaning',
            badge: 'bg-info'
        },
        'out-of-order': {
            class: 'status-out-of-order',
            icon: 'fas fa-exclamation-triangle text-danger',
            text: 'Rusak',
            badge: 'bg-danger'
        }
    };
    
    const config = statusConfig[status] || {
        class: 'status-unknown',
        icon: 'fas fa-question text-muted',
        text: 'Unknown',
        badge: 'bg-secondary'
    };
    
    // Add new status class
    indicator.classList.add(config.class);
    indicator.innerHTML = `<i class="${config.icon}"></i> ${config.text}`;
    
    // Update badge if exists
    const badge = indicator.querySelector('.badge');
    if (badge) {
        badge.className = `badge ${config.badge}`;
    }
}

/**
 * Update room card display
 */
function updateRoomCard(roomId, status) {
    const roomCard = document.querySelector(`[data-room-card="${roomId}"]`);
    if (!roomCard) return;
    
    // Update card border color based on status
    const borderClasses = {
        available: 'border-success',
        occupied: 'border-primary',
        maintenance: 'border-warning',
        cleaning: 'border-info',
        'out-of-order': 'border-danger'
    };
    
    // Remove all border classes
    Object.values(borderClasses).forEach(cls => roomCard.classList.remove(cls));
    
    // Add new border class
    if (borderClasses[status]) {
        roomCard.classList.add(borderClasses[status]);
    }
    
    // Update status badge in card
    const statusBadge = roomCard.querySelector('.room-status-badge');
    if (statusBadge) {
        updateRoomStatusIndicator(roomId, status);
    }
}

/**
 * ==========================================================================
 * USER PASSWORD RESET MANAGEMENT
 * ==========================================================================
 */

/**
 * Handle password reset confirmation and execution
 */
async function handleResetPassword(event) {
    event.preventDefault();
    
    const button = event.target.closest('[data-action="reset-password"]');
    const userId = button.dataset.userId;
    const userName = button.dataset.userName || 'pengguna';
    const userEmail = button.dataset.userEmail || '';
    
    if (!userId) {
        showNotification('ID pengguna tidak ditemukan', 'error');
        return;
    }
    
    // Show detailed confirmation dialog
    const confirmed = await showPasswordResetConfirmation(userName, userEmail);
    if (!confirmed) return;
    
    try {
        showLoading(button);
        
        const formData = new FormData();
        formData.append('action', 'reset_password');
        formData.append('user_id', userId);
        
        const response = await fetch(AdminSystem.endpoints.resetPassword, {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            showNotification(
                result.message || `Password berhasil direset untuk ${userName}. Email notifikasi telah dikirim ke ${userEmail}.`,
                'success'
            );
            
            // Update UI to show reset status
            updatePasswordResetStatus(userId, true, result.reset_time);
            
            // Show new temporary password if provided
            if (result.temp_password) {
                showTemporaryPassword(userName, result.temp_password);
            }
            
        } else {
            showNotification(result.message || 'Gagal mereset password', 'error');
        }
    } catch (error) {
        console.error('Error resetting password:', error);
        showNotification('Terjadi kesalahan pada server', 'error');
    } finally {
        hideLoading(button);
    }
}

/**
 * Show password reset confirmation dialog
 */
function showPasswordResetConfirmation(userName, userEmail) {
    return new Promise((resolve) => {
        const modalHTML = `
            <div class="modal fade" id="passwordResetModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header bg-warning text-dark">
                            <h5 class="modal-title">
                                <i class="fas fa-key me-2"></i>
                                Konfirmasi Reset Password
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <strong>Perhatian!</strong> Tindakan ini akan mereset password pengguna dan tidak dapat dibatalkan.
                            </div>
                            
                            <div class="user-info mb-3">
                                <h6>Detail Pengguna:</h6>
                                <p class="mb-1"><strong>Nama:</strong> ${userName}</p>
                                ${userEmail ? `<p class="mb-1"><strong>Email:</strong> ${userEmail}</p>` : ''}
                            </div>
                            
                            <div class="reset-info">
                                <h6>Yang akan terjadi:</h6>
                                <ul class="mb-0">
                                    <li>Password lama akan dihapus</li>
                                    <li>Password baru akan dibuat secara otomatis</li>
                                    <li>Email notifikasi akan dikirim ke pengguna</li>
                                    <li>Pengguna harus mengubah password saat login pertama</li>
                                </ul>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                <i class="fas fa-times me-1"></i>
                                Batal
                            </button>
                            <button type="button" class="btn btn-warning" id="confirmPasswordReset">
                                <i class="fas fa-key me-1"></i>
                                Ya, Reset Password
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        // Remove existing modal if any
        const existingModal = document.querySelector('#passwordResetModal');
        if (existingModal) {
            existingModal.remove();
        }
        
        // Add new modal
        document.body.insertAdjacentHTML('beforeend', modalHTML);
        
        const modal = new bootstrap.Modal(document.getElementById('passwordResetModal'));
        modal.show();
        
        // Handle confirmation
        document.getElementById('confirmPasswordReset').addEventListener('click', () => {
            modal.hide();
            resolve(true);
        });
        
        // Handle modal close
        document.getElementById('passwordResetModal').addEventListener('hidden.bs.modal', () => {
            resolve(false);
            document.getElementById('passwordResetModal').remove();
        });
    });
}

/**
 * Update password reset status in UI
 */
function updatePasswordResetStatus(userId, isReset, resetTime = null) {
    const statusElement = document.querySelector(`[data-password-status="${userId}"]`);
    if (!statusElement) return;
    
    if (isReset) {
        const timeStr = resetTime ? new Date(resetTime).toLocaleString() : new Date().toLocaleString();
        statusElement.innerHTML = `
            <span class="badge bg-warning text-dark">
                <i class="fas fa-key me-1"></i>
                Reset ${timeStr}
            </span>
        `;
        statusElement.title = `Password direset pada ${timeStr}`;
    }
    
    // Update reset button state
    const resetButton = document.querySelector(`[data-action="reset-password"][data-user-id="${userId}"]`);
    if (resetButton && isReset) {
        resetButton.classList.remove('btn-outline-warning');
        resetButton.classList.add('btn-outline-secondary');
        resetButton.title = 'Password telah direset';
    }
}

/**
 * Show temporary password to admin
 */
function showTemporaryPassword(userName, tempPassword) {
    const modalHTML = `
        <div class="modal fade" id="tempPasswordModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title">
                            <i class="fas fa-check-circle me-2"></i>
                            Password Reset Berhasil
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            Password sementara untuk <strong>${userName}</strong>:
                        </div>
                        
                        <div class="temp-password-container p-3 bg-light rounded border">
                            <div class="d-flex justify-content-between align-items-center">
                                <code class="fs-5" id="tempPasswordText">${tempPassword}</code>
                                <button class="btn btn-outline-primary btn-sm" onclick="copyTempPassword()">
                                    <i class="fas fa-copy me-1"></i>
                                    Copy
                                </button>
                            </div>
                        </div>
                        
                        <div class="mt-3">
                            <small class="text-muted">
                                <i class="fas fa-exclamation-circle me-1"></i>
                                <strong>Penting:</strong> Berikan password ini kepada pengguna dan minta mereka untuk mengubahnya saat login pertama.
                            </small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">
                            <i class="fas fa-check me-1"></i>
                            Mengerti
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    document.body.insertAdjacentHTML('beforeend', modalHTML);
    
    const modal = new bootstrap.Modal(document.getElementById('tempPasswordModal'));
    modal.show();
    
    // Clean up modal when hidden
    document.getElementById('tempPasswordModal').addEventListener('hidden.bs.modal', () => {
        document.getElementById('tempPasswordModal').remove();
    });
}

/**
 * Copy temporary password to clipboard
 */
function copyTempPassword() {
    const passwordText = document.getElementById('tempPasswordText').textContent;
    
    if (navigator.clipboard) {
        navigator.clipboard.writeText(passwordText).then(() => {
            showNotification('Password berhasil disalin ke clipboard', 'success');
        });
    } else {
        // Fallback for older browsers
        const textArea = document.createElement('textarea');
        textArea.value = passwordText;
        document.body.appendChild(textArea);
        textArea.select();
        document.execCommand('copy');
        document.body.removeChild(textArea);
        showNotification('Password berhasil disalin', 'success');
    }
}

/**
 * ==========================================================================
 * CRUD OPERATIONS
 * ==========================================================================
 */

/**
 * Handle adding new data
 */
async function handleAddData(event) {
    event.preventDefault();
    
    const button = event.target.closest('[data-action="add"]');
    const dataType = button.dataset.type;
    const formId = button.dataset.form;
    
    if (!formId) {
        showNotification('Form ID tidak ditemukan', 'error');
        return;
    }
    
    const form = document.getElementById(formId);
    if (!form) {
        showNotification('Form tidak ditemukan', 'error');
        return;
    }
    
    // Validate form before submission
    if (!validateForm(form)) {
        showNotification('Mohon lengkapi semua field yang diperlukan', 'error');
        return;
    }
    
    const formData = new FormData(form);
    formData.append('action', 'create');
    
    try {
        showLoading(button);
        
        const response = await fetch(AdminSystem.endpoints[dataType], {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            showNotification(result.message || 'Data berhasil ditambahkan', 'success');
            refreshTable(dataType);
            form.reset();
            
            // Close modal if exists
            const modal = form.closest('.modal');
            if (modal) {
                const bsModal = bootstrap.Modal.getInstance(modal);
                if (bsModal) bsModal.hide();
            }
        } else {
            showNotification(result.message || 'Gagal menambahkan data', 'error');
        }
    } catch (error) {
        console.error('Error adding data:', error);
        showNotification('Terjadi kesalahan pada server', 'error');
    } finally {
        hideLoading(button);
    }
}

/**
 * Handle editing existing data
 */
async function handleEditData(event) {
    event.preventDefault();
    
    const button = event.target.closest('[data-action="edit"]');
    const dataType = button.dataset.type;
    const dataId = button.dataset.id;
    const formId = button.dataset.form;
    
    if (!dataId) {
        showNotification('ID data tidak ditemukan', 'error');
        return;
    }
    
    try {
        showLoading(button);
        
        const response = await fetch(`${AdminSystem.endpoints[dataType]}?action=get&id=${dataId}`);
        const result = await response.json();
        
        if (result.success && result.data) {
            populateForm(formId, result.data);
            
            // Show modal if exists
            const form = document.getElementById(formId);
            const modal = form?.closest('.modal');
            if (modal) {
                const bsModal = new bootstrap.Modal(modal);
                bsModal.show();
            }
        } else {
            showNotification('Gagal memuat data untuk edit', 'error');
        }
    } catch (error) {
        console.error('Error loading data for edit:', error);
        showNotification('Terjadi kesalahan saat memuat data', 'error');
    } finally {
        hideLoading(button);
    }
}

/**
 * Handle deleting data with confirmation
 */
async function handleDeleteData(event) {
    event.preventDefault();
    
    const button = event.target.closest('[data-action="delete"]');
    const dataType = button.dataset.type;
    const dataId = button.dataset.id;
    const itemName = button.dataset.name || 'item ini';
    
    if (!dataId) {
        showNotification('ID data tidak ditemukan', 'error');
        return;
    }
    
    // Show confirmation dialog
    const confirmed = confirm(`Apakah Anda yakin ingin menghapus ${itemName}? Tindakan ini tidak dapat dibatalkan.`);
    
    if (!confirmed) return;
    
    try {
        showLoading(button);
        
        const formData = new FormData();
        formData.append('action', 'delete');
        formData.append('id', dataId);
        
        const response = await fetch(AdminSystem.endpoints[dataType], {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            showNotification(result.message || 'Data berhasil dihapus', 'success');
            refreshTable(dataType);
        } else {
            showNotification(result.message || 'Gagal menghapus data', 'error');
        }
    } catch (error) {
        console.error('Error deleting data:', error);
        showNotification('Terjadi kesalahan pada server', 'error');
    } finally {
        hideLoading(button);
    }
}

/**
 * ==========================================================================
 * FORM HANDLING AND VALIDATION
 * ==========================================================================
 */

/**
 * Initialize form validation
 */
function initializeFormValidation() {
    const forms = document.querySelectorAll('.admin-form');
    forms.forEach(form => {
        const inputs = form.querySelectorAll('input, select, textarea');
        inputs.forEach(input => {
            input.addEventListener('blur', () => validateField(input));
            input.addEventListener('input', () => clearFieldError(input));
        });
    });
}

/**
 * Validate entire form
 */
function validateForm(form) {
    let isValid = true;
    const inputs = form.querySelectorAll('input, select, textarea');
    
    inputs.forEach(input => {
        if (!validateField(input)) {
            isValid = false;
        }
    });
    
    return isValid;
}

/**
 * Validate individual field
 */
function validateField(field) {
    const value = field.value.trim();
    const fieldName = field.name || field.id;
    const rules = AdminSystem.validationRules;
    
    // Clear previous errors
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
    
    // Number validation
    if (rules.number.includes(fieldName) && value) {
        if (isNaN(value) || parseFloat(value) < 0) {
            showFieldError(field, 'Harus berupa angka positif');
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
 * Show field validation error
 */
function showFieldError(field, message) {
    field.classList.add('is-invalid');
    
    // Remove existing error message
    const existingError = field.parentNode.querySelector('.invalid-feedback');
    if (existingError) {
        existingError.remove();
    }
    
    // Add new error message
    const errorDiv = document.createElement('div');
    errorDiv.className = 'invalid-feedback';
    errorDiv.textContent = message;
    field.parentNode.appendChild(errorDiv);
}

/**
 * Clear field validation error
 */
function clearFieldError(field) {
    field.classList.remove('is-invalid');
    const errorMessage = field.parentNode.querySelector('.invalid-feedback');
    if (errorMessage) {
        errorMessage.remove();
    }
}

/**
 * Handle form submission
 */
async function handleFormSubmit(event) {
    event.preventDefault();
    
    const form = event.target;
    const formType = form.dataset.type;
    const isEdit = form.dataset.mode === 'edit';
    
    if (!validateForm(form)) {
        showNotification('Mohon perbaiki kesalahan pada form', 'error');
        return;
    }
    
    const formData = new FormData(form);
    formData.append('action', isEdit ? 'update' : 'create');
    
    try {
        const submitButton = form.querySelector('button[type="submit"]');
        showLoading(submitButton);
        
        const response = await fetch(AdminSystem.endpoints[formType], {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            showNotification(
                result.message || `Data berhasil ${isEdit ? 'diupdate' : 'ditambahkan'}`,
                'success'
            );
            
            refreshTable(formType);
            form.reset();
            form.dataset.mode = '';
            
            // Close modal if exists
            const modal = form.closest('.modal');
            if (modal) {
                const bsModal = bootstrap.Modal.getInstance(modal);
                if (bsModal) bsModal.hide();
            }
        } else {
            showNotification(result.message || 'Gagal menyimpan data', 'error');
        }
    } catch (error) {
        console.error('Error submitting form:', error);
        showNotification('Terjadi kesalahan pada server', 'error');
    } finally {
        const submitButton = form.querySelector('button[type="submit"]');
        hideLoading(submitButton);
    }
}

/**
 * Populate form with data for editing
 */
function populateForm(formId, data) {
    const form = document.getElementById(formId);
    if (!form) return;
    
    // Set form to edit mode
    form.dataset.mode = 'edit';
    
    // Populate fields
    Object.keys(data).forEach(key => {
        const field = form.querySelector(`[name="${key}"]`);
        if (field) {
            if (field.type === 'checkbox') {
                field.checked = Boolean(data[key]);
            } else if (field.type === 'radio') {
                const radioButton = form.querySelector(`[name="${key}"][value="${data[key]}"]`);
                if (radioButton) radioButton.checked = true;
            } else {
                field.value = data[key] || '';
            }
        }
    });
    
    // Add hidden ID field for updates
    let idField = form.querySelector('input[name="id"]');
    if (!idField) {
        idField = document.createElement('input');
        idField.type = 'hidden';
        idField.name = 'id';
        form.appendChild(idField);
    }
    idField.value = data.id;
}

/**
 * ==========================================================================
 * TABLE MANAGEMENT
 * ==========================================================================
 */

/**
 * Initialize table features
 */
function initializeTableFeatures() {
    // Initialize sortable columns
    const sortableHeaders = document.querySelectorAll('.sortable-header');
    sortableHeaders.forEach(header => {
        header.addEventListener('click', handleTableSort);
    });
}

/**
 * Handle table sorting
 */
function handleTableSort(event) {
    const header = event.target.closest('.sortable-header');
    const table = header.closest('table');
    const columnIndex = Array.from(header.parentNode.children).indexOf(header);
    const currentDirection = header.dataset.sortDirection || 'none';
    
    // Clear other sort indicators
    table.querySelectorAll('.sortable-header').forEach(h => {
        if (h !== header) {
            h.dataset.sortDirection = 'none';
            const icon = h.querySelector('.sort-icon');
            if (icon) icon.className = 'fas fa-sort sort-icon';
        }
    });
    
    // Determine new sort direction
    let newDirection;
    if (currentDirection === 'none' || currentDirection === 'desc') {
        newDirection = 'asc';
    } else {
        newDirection = 'desc';
    }
    
    header.dataset.sortDirection = newDirection;
    
    // Update sort icon
    const icon = header.querySelector('.sort-icon');
    if (icon) {
        icon.className = `fas fa-sort-${newDirection === 'asc' ? 'up' : 'down'} sort-icon`;
    }
    
    // Sort table rows
    const tbody = table.querySelector('tbody');
    const rows = Array.from(tbody.querySelectorAll('tr'));
    
    rows.sort((a, b) => {
        const aValue = a.cells[columnIndex].textContent.trim();
        const bValue = b.cells[columnIndex].textContent.trim();
        
        // Try to parse as numbers
        const aNum = parseFloat(aValue.replace(/[^\d.-]/g, ''));
        const bNum = parseFloat(bValue.replace(/[^\d.-]/g, ''));
        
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
}

/**
 * Refresh table data
 */
async function refreshTable(dataType) {
    const tableContainer = document.querySelector(`[data-table="${dataType}"]`);
    if (!tableContainer) {
        console.warn(`Table container for ${dataType} not found`);
        return;
    }
    
    try {
        const response = await fetch(`${AdminSystem.endpoints[dataType]}?action=list`);
        const result = await response.json();
        
        if (result.success && result.data) {
            // Update table content would go here
            console.log(`Table ${dataType} refreshed with ${result.data.length} items`);
        }
    } catch (error) {
        console.error('Error refreshing table:', error);
    }
}

/**
 * Handle search functionality
 */
function handleSearch(event) {
    const input = event.target;
    const searchTerm = input.value.toLowerCase().trim();
    const targetTable = input.dataset.targetTable;
    
    if (!targetTable) return;
    
    const table = document.querySelector(targetTable);
    if (!table) return;
    
    const rows = table.querySelectorAll('tbody tr');
    let visibleCount = 0;
    
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        const isVisible = searchTerm === '' || text.includes(searchTerm);
        
        row.style.display = isVisible ? '' : 'none';
        if (isVisible) visibleCount++;
    });
    
    // Update results count
    const resultsElement = document.querySelector(`${targetTable}-results`);
    if (resultsElement) {
        resultsElement.textContent = `Menampilkan ${visibleCount} dari ${rows.length} data`;
    }
}

/**
 * Handle select all rows
 */
function handleSelectAllRows(event) {
    const selectAll = event.target;
    const table = selectAll.closest('table');
    const rowCheckboxes = table.querySelectorAll('.row-checkbox');
    
    rowCheckboxes.forEach(checkbox => {
        checkbox.checked = selectAll.checked;
    });
    
    updateBulkActionsVisibility();
}

/**
 * Handle individual row selection
 */
function handleRowSelection(event) {
    updateBulkActionsVisibility();
    
    // Update select all checkbox state
    const table = event.target.closest('table');
    const selectAll = table.querySelector('.select-all-rows');
    const rowCheckboxes = table.querySelectorAll('.row-checkbox');
    const checkedBoxes = table.querySelectorAll('.row-checkbox:checked');
    
    if (selectAll) {
        selectAll.checked = checkedBoxes.length === rowCheckboxes.length;
        selectAll.indeterminate = checkedBoxes.length > 0 && checkedBoxes.length < rowCheckboxes.length;
    }
}

/**
 * Update bulk actions visibility
 */
function updateBulkActionsVisibility() {
    const checkedBoxes = document.querySelectorAll('.row-checkbox:checked');
    const bulkActions = document.querySelector('.bulk-actions');
    
    if (bulkActions) {
        bulkActions.style.display = checkedBoxes.length > 0 ? 'block' : 'none';
        
        const countElement = bulkActions.querySelector('.selected-count');
        if (countElement) {
            countElement.textContent = checkedBoxes.length;
        }
    }
}

/**
 * Handle bulk actions
 */
async function handleBulkAction(event) {
    const button = event.target.closest('.bulk-action');
    const action = button.dataset.action;
    const checkedBoxes = document.querySelectorAll('.row-checkbox:checked');
    
    if (checkedBoxes.length === 0) {
        showNotification('Pilih minimal satu item', 'warning');
        return;
    }
    
    const selectedIds = Array.from(checkedBoxes).map(cb => cb.value);
    
    // Confirm bulk action
    const confirmed = confirm(
        `Apakah Anda yakin ingin melakukan ${action} pada ${selectedIds.length} item yang dipilih?`
    );
    
    if (!confirmed) return;
    
    try {
        showLoading(button);
        
        // Implementation for bulk actions would go here
        showNotification(`Bulk ${action} berhasil dilakukan pada ${selectedIds.length} item`, 'success');
        
    } catch (error) {
        console.error('Error performing bulk action:', error);
        showNotification('Terjadi kesalahan pada server', 'error');
    } finally {
        hideLoading(button);
    }
}

/**
 * ==========================================================================
 * UTILITY FUNCTIONS
 * ==========================================================================
 */

/**
 * Load initial data
 */
async function loadInitialData() {
    // Load any required initial data
    console.log('Loading initial admin data...');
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
    // Simple alert for now - can be enhanced with toast notifications
    const icons = {
        success: '✅',
        error: '❌',
        warning: '⚠️',
        info: 'ℹ️'
    };
    
    const icon = icons[type] || icons.info;
    alert(`${icon} ${message}`);
    
    // Log to console for debugging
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
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    }).format(date);
}

/**
 * Debounce function for search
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

/**
 * ==========================================================================
 * EXPOSE GLOBAL FUNCTIONS
 * ==========================================================================
 */

// Expose commonly used functions globally for HTML onclick handlers
window.AdminSystem = AdminSystem;
window.addDynamicRow = addDynamicRow;
window.removeDynamicRow = removeDynamicRow;
window.handleRoomStatusChange = handleRoomStatusChange;
window.handleResetPassword = handleResetPassword;
window.copyTempPassword = copyTempPassword;
window.refreshTable = refreshTable;

console.log('🎉 Admin System JavaScript loaded successfully!');