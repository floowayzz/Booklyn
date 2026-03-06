// assets/js/script.js

// Toggle sidebar di mobile
function toggleSidebar() {
    const sidebar = document.querySelector('.sidebar');
    sidebar.classList.toggle('active');
}

// Confirm sebelum hapus
function confirmDelete(message = 'Apakah Anda yakin ingin menghapus?') {
    return confirm(message);
}

// Format currency
function formatCurrency(amount) {
    return 'Rp ' + amount.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

// Real-time notification
function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = `notification notification-${type}`;
    notification.textContent = message;
    
    document.body.appendChild(notification);
    
    setTimeout(() => {
        notification.remove();
    }, 3000);
}

// Auto-hide alerts
document.addEventListener('DOMContentLoaded', function() {
    // Auto-hide alerts setelah 5 detik
    setTimeout(() => {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            alert.style.transition = 'opacity 0.5s';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 500);
        });
    }, 5000);
    
    // Real-time chat indicator
    function updateChatIndicator() {
        fetch('check_new_messages.php')
            .then(response => response.json())
            .then(data => {
                const chatBtn = document.querySelector('a[href*="chat"]');
                if (data.hasNewMessages) {
                    chatBtn.innerHTML += ' <span class="badge badge-danger">New</span>';
                }
            });
    }
    
    // Update setiap 30 detik
    setInterval(updateChatIndicator, 30000);
});