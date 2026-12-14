if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker
            .register('/sw.js')
            .catch((error) => {
                console.error('Gagal mendaftarkan Service Worker ReLoop:', error);
            });
    });
}

let deferredInstallPrompt = null;
const INSTALL_DISMISS_KEY = 'reloop-pwa-install-dismissed';
const standaloneMediaQuery = window.matchMedia('(display-mode: standalone)');

function isStandaloneMode() {
    return (
        standaloneMediaQuery.matches ||
        window.navigator.standalone === true
    );
}

function isBannerDismissed() {
    try {
        return sessionStorage.getItem(INSTALL_DISMISS_KEY) === '1';
    } catch {
        return false;
    }
}

function setBannerVisible(visible) {
    const banners = document.querySelectorAll('[data-pwa-install-banner]');
    banners.forEach((banner) => {
        banner.hidden = !visible;
    });
}

function hideInstallUI() {
    setBannerVisible(false);
    const triggers = document.querySelectorAll('[data-pwa-install-trigger]');
    triggers.forEach((button) => {
        button.hidden = true;
    });
}

if (typeof standaloneMediaQuery.addEventListener === 'function') {
    standaloneMediaQuery.addEventListener('change', (event) => {
        if (event.matches) {
            deferredInstallPrompt = null;
            hideInstallUI();
        }
    });
}

window.addEventListener('beforeinstallprompt', (event) => {
    if (isStandaloneMode()) {
        hideInstallUI();
        return;
    }

    event.preventDefault();
    deferredInstallPrompt = event;

    if (!isBannerDismissed()) {
        setBannerVisible(true);
    }

    window.dispatchEvent(new CustomEvent('reloop:pwa-install-available'));
});

window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;
    hideInstallUI();
    window.dispatchEvent(new CustomEvent('reloop:pwa-installed'));
});

async function triggerInstallPrompt() {
    if (isStandaloneMode() || !deferredInstallPrompt) {
        return null;
    }

    const promptEvent = deferredInstallPrompt;
    deferredInstallPrompt = null;

    await promptEvent.prompt();
    const choiceResult = await promptEvent.userChoice;

    if (choiceResult && choiceResult.outcome === 'accepted') {
        hideInstallUI();
    } else {
        setBannerVisible(false);
    }

    return choiceResult;
}

function bindInstallBannerControls() {
    if (isStandaloneMode()) {
        hideInstallUI();
        return;
    }

    const triggers = document.querySelectorAll('[data-pwa-install-trigger]');
    triggers.forEach((button) => {
        button.addEventListener('click', () => {
            triggerInstallPrompt();
        });
    });

    const dismissButtons = document.querySelectorAll('[data-pwa-install-dismiss]');
    dismissButtons.forEach((button) => {
        button.addEventListener('click', () => {
            setBannerVisible(false);
            try {
                sessionStorage.setItem(INSTALL_DISMISS_KEY, '1');
            } catch {
                // Abaikan jika sessionStorage tidak tersedia
            }
        });
    });

    if (deferredInstallPrompt && !isBannerDismissed()) {
        setBannerVisible(true);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindInstallBannerControls);
} else {
    bindInstallBannerControls();
}

window.ReLoopPWA = {
    isInstalled: isStandaloneMode,
    canInstall: () => !isStandaloneMode() && Boolean(deferredInstallPrompt),
    promptInstall: triggerInstallPrompt,
};
