<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$toastMsg = $_SESSION['toast_message'] ?? '';
$toastType = $_SESSION['toast_type'] ?? 'success'; // 'success' | 'info' | 'error'
unset($_SESSION['toast_message'], $_SESSION['toast_type']);
?>

<?php if (!empty($toastMsg)): ?>
<style>
    .ss-toast-container {
        position: fixed;
        top: 24px;
        right: 24px;
        z-index: 9999;
        display: flex;
        flex-direction: column;
        gap: 10px;
        max-width: 360px;
    }
    .ss-toast {
        background: #fffaf4;
        color: #1a1a1a;
        border: 1px solid #fbd38daa;
        border-left: 5px solid #ff6b00;
        border-radius: 12px;
        padding: 14px 18px;
        box-shadow: 0 10px 25px rgba(26, 26, 26, 0.12);
        font-family: 'DM Sans', sans-serif;
        font-size: 0.92rem;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 10px;
        opacity: 0;
        transform: translateX(30px);
        transition: opacity 0.3s ease, transform 0.3s ease;
    }
    .ss-toast.ss-toast--info {
        border-left-color: #ff6b00;
    }
    .ss-toast.ss-toast--error {
        border-left-color: #e53e3e;
        background: #fff5f5;
        border-color: #fed7d7;
    }
    .ss-toast.show {
        opacity: 1;
        transform: translateX(0);
    }
</style>

<div class="ss-toast-container" aria-live="polite">
    <div id="ssToast" class="ss-toast ss-toast--<?= htmlspecialchars($toastType, ENT_QUOTES, 'UTF-8') ?>">
        <span>
            <?php if ($toastType === 'error'): ?>⚠️
            <?php elseif ($toastType === 'info'): ?>ℹ️
            <?php else: ?>✅
            <?php endif; ?>
        </span>
        <span><?= htmlspecialchars($toastMsg, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
</div>

<script>
    (function () {
        const toast = document.getElementById('ssToast');
        if (!toast) return;
        requestAnimationFrame(() => toast.classList.add('show'));

        setTimeout(() => {
            toast.classList.remove('show');
            setTimeout(() => {
                const wrap = toast.parentElement;
                if (wrap) wrap.remove();
            }, 300);
        }, 3500);
    })();
</script>
<?php endif; ?>