/**
 * Badawy Inventory System - Main JavaScript
 * Handles UI interactions and dynamic functionality
 */

document.addEventListener('DOMContentLoaded', function() {
    
    // ============================================
    // Sidebar Toggle (Mobile)
    // ============================================
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebar = document.querySelector('.sidebar');
    
    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', function() {
            sidebar.classList.toggle('active');
        });
        
        // Close sidebar when clicking outside
        document.addEventListener('click', function(e) {
            if (window.innerWidth <= 992) {
                if (!sidebar.contains(e.target) && !sidebarToggle.contains(e.target)) {
                    sidebar.classList.remove('active');
                }
            }
        });
    }
    
    // ============================================
    // Modal Functions
    // ============================================
    window.showModal = function(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }
    };
    
    window.hideModal = function(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('active');
            document.body.style.overflow = '';
        }
    };
    
    // Close modal when clicking outside
    document.querySelectorAll('.modal').forEach(modal => {
        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                modal.classList.remove('active');
                document.body.style.overflow = '';
            }
        });
    });
    
    // Close modal with Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal.active').forEach(modal => {
                modal.classList.remove('active');
                document.body.style.overflow = '';
            });
        }
    });
    
    // ============================================
    // Alert Auto-Dismiss
    // ============================================
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        // Add close button
        const closeBtn = document.createElement('button');
        closeBtn.innerHTML = '&times;';
        closeBtn.style.cssText = 'background:none;border:none;font-size:20px;cursor:pointer;margin-left:auto;';
        closeBtn.addEventListener('click', () => alert.remove());
        alert.appendChild(closeBtn);
        
        // Auto dismiss after 5 seconds (except for error alerts)
        if (!alert.classList.contains('alert-error')) {
            setTimeout(() => {
                alert.style.opacity = '0';
                alert.style.transition = 'opacity 0.3s';
                setTimeout(() => alert.remove(), 300);
            }, 5000);
        }
    });
    
    // ============================================
    // Confirm Dialogs
    // ============================================
    document.querySelectorAll('[data-confirm]').forEach(element => {
        element.addEventListener('click', function(e) {
            const message = this.dataset.confirm || 'Are you sure?';
            if (!confirm(message)) {
                e.preventDefault();
            }
        });
    });
    
    // ============================================
    // Form Validation
    // ============================================
    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', function(e) {
            // Prevent double submit
            const submitBtn = this.querySelector('[type="submit"]');
            if (submitBtn && submitBtn.dataset.submitting === 'true') {
                e.preventDefault();
                return;
            }
            
            if (submitBtn) {
                submitBtn.dataset.submitting = 'true';
                submitBtn.disabled = true;
                const originalText = submitBtn.innerHTML;
                submitBtn.innerHTML = '⏳ Processing...';
                
                // Re-enable after 5 seconds (fallback)
                setTimeout(() => {
                    submitBtn.disabled = false;
                    submitBtn.dataset.submitting = 'false';
                    submitBtn.innerHTML = originalText;
                }, 5000);
            }
        });
    });
    
    // ============================================
    // Number Input Formatting
    // ============================================
    document.querySelectorAll('input[type="number"]').forEach(input => {
        // Prevent scroll changing value
        input.addEventListener('wheel', function(e) {
            if (document.activeElement === this) {
                e.preventDefault();
            }
        }, { passive: false });
    });
    
    // ============================================
    // Search Input Clear
    // ============================================
    document.querySelectorAll('input[type="search"], input[name="search"]').forEach(input => {
        input.addEventListener('keyup', function(e) {
            if (e.key === 'Escape') {
                this.value = '';
            }
        });
    });
    
    // ============================================
    // Table Row Click (for mobile)
    // ============================================
    document.querySelectorAll('.table tbody tr').forEach(row => {
        const link = row.querySelector('a');
        if (link) {
            row.style.cursor = 'pointer';
            row.addEventListener('click', function(e) {
                if (e.target.tagName !== 'A' && e.target.tagName !== 'BUTTON' && !e.target.closest('button')) {
                    link.click();
                }
            });
        }
    });
    
    // ============================================
    // Date Input Defaults
    // ============================================
    document.querySelectorAll('input[type="date"]').forEach(input => {
        if (!input.value && input.dataset.default === 'today') {
            input.value = new Date().toISOString().split('T')[0];
        }
    });
    
    // ============================================
    // Print Button
    // ============================================
    document.querySelectorAll('[data-print]').forEach(btn => {
        btn.addEventListener('click', function() {
            window.print();
        });
    });
    
    // ============================================
    // Tooltip Initialization
    // ============================================
    document.querySelectorAll('[title]').forEach(element => {
        // Simple native tooltip is used - can be enhanced with custom tooltips
    });
    
    // ============================================
    // Focus first input in modals
    // ============================================
    document.querySelectorAll('.modal').forEach(modal => {
        const observer = new MutationObserver(mutations => {
            mutations.forEach(mutation => {
                if (mutation.attributeName === 'class' && modal.classList.contains('active')) {
                    const firstInput = modal.querySelector('input:not([type="hidden"]), select, textarea');
                    if (firstInput) {
                        firstInput.focus();
                    }
                }
            });
        });
        
        observer.observe(modal, { attributes: true });
    });
    
    // ============================================
    // Keyboard Shortcuts
    // ============================================
    const base = (typeof window.APP_BASE !== 'undefined') ? window.APP_BASE : '';
    document.addEventListener('keydown', function(e) {
        // Alt + N = New Invoice
        if (e.altKey && e.key === 'n') {
            e.preventDefault();
            window.location.href = base + '/sales/create_invoice.php';
        }
        
        // Alt + P = Products
        if (e.altKey && e.key === 'p') {
            e.preventDefault();
            window.location.href = base + '/products/list.php';
        }
        
        // Alt + I = Inventory
        if (e.altKey && e.key === 'i') {
            e.preventDefault();
            window.location.href = base + '/inventory/stock_in.php';
        }
    });
    
    // ============================================
    // Format Currency Display
    // ============================================
    window.formatCurrency = function(amount, currency = 'EGP') {
        return new Intl.NumberFormat('en-EG', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }).format(amount) + ' ' + currency;
    };
    
    // ============================================
    // Format Number Display
    // ============================================
    window.formatNumber = function(num) {
        return new Intl.NumberFormat('en-EG').format(num);
    };
    
    // ============================================
    // Utility: Escape HTML
    // ============================================
    window.escapeHtml = function(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    };
    
    // ============================================
    // Auto-select input content on focus
    // ============================================
    document.querySelectorAll('input[type="number"]').forEach(input => {
        input.addEventListener('focus', function() {
            this.select();
        });
    });

});

// ============================================
// Console welcome message
// ============================================
console.log('%c📦 Badawy Inventory System', 'font-size: 20px; font-weight: bold; color: #3b82f6;');
console.log('%cGypsum Board Warehouse Management', 'font-size: 12px; color: #64748b;');
