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

function isStandaloneMode() {
    return (
        window.matchMedia('(display-mode: standalone)').matches ||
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
    const banner = document.querySelector('[data-pwa-install-banner]');
    if (!banner) {
        return;
    }

    banner.hidden = !visible;
}

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstallPrompt = event;

    if (!isStandaloneMode() && !isBannerDismissed()) {
        setBannerVisible(true);
    }

    window.dispatchEvent(new CustomEvent('reloop:pwa-install-available'));
});

window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;
    setBannerVisible(false);
    window.dispatchEvent(new CustomEvent('reloop:pwa-installed'));
});

async function triggerInstallPrompt() {
    if (!deferredInstallPrompt) {
        return null;
    }

    const promptEvent = deferredInstallPrompt;
    deferredInstallPrompt = null;

    await promptEvent.prompt();
    const choiceResult = await promptEvent.userChoice;
    setBannerVisible(false);

    return choiceResult;
}

function bindInstallBannerControls() {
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

    if (deferredInstallPrompt && !isStandaloneMode() && !isBannerDismissed()) {
        setBannerVisible(true);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindInstallBannerControls);
} else {
    bindInstallBannerControls();
}

window.ReLoopPWA = {
    canInstall: () => Boolean(deferredInstallPrompt),
    promptInstall: triggerInstallPrompt,
};
