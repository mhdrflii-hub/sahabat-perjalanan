// Pesan error form/filter harus terlihat, terutama di HP: gulir dan
// fokuskan kotak error begitu halaman hasil validasi dimuat.
const formErrorBox = document.querySelector('[data-form-errors]');

if (formErrorBox) {
    window.requestAnimationFrame(() => {
        formErrorBox.scrollIntoView({ block: 'start' });
        formErrorBox.focus({ preventScroll: true });
    });
}

const pickupDateInput = document.querySelector('#pickup_date');
const returnDateInput = document.querySelector('#return_date');

if (pickupDateInput && returnDateInput) {
    const updateReturnDateRange = () => {
        const minimumDate = pickupDateInput.value || pickupDateInput.min;

        if (!minimumDate) {
            return;
        }

        const maximumDate = new Date(`${minimumDate}T00:00:00Z`);
        maximumDate.setUTCDate(maximumDate.getUTCDate() + 365);
        const maximumDateValue = maximumDate.toISOString().slice(0, 10);

        returnDateInput.min = minimumDate;
        returnDateInput.max = maximumDateValue;

        if (returnDateInput.value && returnDateInput.value < minimumDate) {
            returnDateInput.value = minimumDate;
        } else if (returnDateInput.value && returnDateInput.value > maximumDateValue) {
            returnDateInput.value = maximumDateValue;
        }
    };

    pickupDateInput.addEventListener('change', updateReturnDateRange);
    updateReturnDateRange();
}

const bookingEstimateForm = document.querySelector('[data-booking-estimate]');

if (bookingEstimateForm) {
    const serviceTypeInput = bookingEstimateForm.querySelector('#service_type');
    const carIdInput = bookingEstimateForm.querySelector('[name="car_id"]');
    const estimateMessage = document.querySelector('[data-estimate-message]');
    const estimateDetails = document.querySelector('[data-estimate-details]');
    const estimateError = document.querySelector('[data-estimate-error]');
    const whatsappLink = document.querySelector('[data-estimate-whatsapp]');
    const stickyEstimate = document.querySelector('[data-estimate-sticky]');
    const stickyEstimateText = document.querySelector('[data-estimate-sticky-text]');
    const stickyWhatsappLink = document.querySelector('[data-estimate-sticky-whatsapp]');
    const pickupEstimateInput = bookingEstimateForm.querySelector('#pickup_date');
    const returnEstimateInput = bookingEstimateForm.querySelector('#return_date');
    let estimateTimeout;
    let estimateRequest;

    // Format konsisten dengan tampilan server: Rp800.000 (tanpa spasi).
    const formatCurrency = (amount) => `Rp${new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 0,
    }).format(amount)}`;

    const formatDate = (date) => new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        timeZone: 'Asia/Jakarta',
    }).format(new Date(`${date}T12:00:00+07:00`));

    const updateWhatsappLink = (carName, serviceType) => {
        const serviceLabel = serviceType === 'with_driver' ? 'Dengan Driver' : 'Lepas kunci';
        const whatsappUrl = new URL(bookingEstimateForm.dataset.whatsappUrl, window.location.origin);
        const message = `Halo Sahabat Perjalanan, saya ingin menanyakan tarif layanan ${serviceLabel} untuk ${carName}.`;

        whatsappUrl.searchParams.set('text', message);
        whatsappLink.href = whatsappUrl.toString();
        if (stickyWhatsappLink) stickyWhatsappLink.href = whatsappUrl.toString();
    };

    const showStickyEstimate = (text, showWhatsapp = false) => {
        if (!stickyEstimate || !stickyEstimateText) return;
        stickyEstimateText.textContent = text;
        stickyEstimate.hidden = false;
        if (stickyWhatsappLink) stickyWhatsappLink.hidden = !showWhatsapp;
    };

    const clearEstimate = (message) => {
        estimateMessage.textContent = message;
        estimateDetails.hidden = true;
        estimateError.hidden = true;
        whatsappLink.hidden = true;
        if (stickyEstimate) stickyEstimate.hidden = true;
    };

    const renderEstimate = (estimate) => {
        const serviceLabel = estimate.service_type === 'with_driver' ? 'Dengan Driver' : 'Lepas kunci';
        const labels = { daily: 'Harian', weekly: 'Mingguan', monthly: 'Bulanan' };

        document.querySelector('[data-estimate-car]').textContent = estimate.car_name;
        document.querySelector('[data-estimate-service]').textContent = serviceLabel;
        document.querySelector('[data-estimate-pickup]').textContent = formatDate(estimate.pickup_date);
        document.querySelector('[data-estimate-return]').textContent = formatDate(estimate.return_date);
        document.querySelector('[data-estimate-duration]').textContent = `${estimate.days} hari`;
        document.querySelector('[data-estimate-subtotal]').textContent = formatCurrency(estimate.total);
        document.querySelector('[data-estimate-total]').textContent = formatCurrency(estimate.total);
        document.querySelector('[data-estimate-tariffs]').replaceChildren(...estimate.items.map((item) => {
            const row = document.createElement('p');
            const label = document.createElement('span');
            const amount = document.createElement('strong');

            label.textContent = `${labels[item.unit] || 'Tarif'} (${item.days} hari) × ${item.quantity}`;
            amount.textContent = `${formatCurrency(item.unit_price)} / paket · ${formatCurrency(item.unit_price * item.quantity)}`;
            row.append(label, amount);

            return row;
        }));
        if (estimate.price_capped && estimate.cap_note) {
            const note = document.createElement('p');
            note.className = 'estimate-cap-note';
            note.textContent = estimate.cap_note;
            document.querySelector('[data-estimate-tariffs]').append(note);
        }
        updateWhatsappLink(estimate.car_name, estimate.service_type);
        estimateMessage.textContent = 'Estimasi biaya sewa berdasarkan jadwal dan tarif yang tersedia.';
        estimateError.hidden = true;
        estimateDetails.hidden = false;
        whatsappLink.hidden = true;
        showStickyEstimate(`Total estimasi ${estimate.days} hari: ${formatCurrency(estimate.total)}`);
    };

    const updateEstimate = async () => {
        window.clearTimeout(estimateTimeout);
        estimateRequest?.abort();

        if (!pickupEstimateInput.value || !returnEstimateInput.value) {
            clearEstimate('Pilih tanggal pengambilan dan pengembalian untuk melihat estimasi biaya sewa.');

            return;
        }

        estimateTimeout = window.setTimeout(async () => {
            estimateRequest = new AbortController();
            const query = new URLSearchParams({
                car_id: carIdInput.value,
                service_type: serviceTypeInput.value,
                pickup_date: pickupEstimateInput.value,
                return_date: returnEstimateInput.value,
            });

            estimateMessage.textContent = 'Menghitung estimasi biaya...';
            estimateDetails.hidden = true;
            estimateError.hidden = true;
            whatsappLink.hidden = true;
            // Jangan tampilkan total lama selama hitung ulang.
            showStickyEstimate('Menghitung estimasi biaya...');

            try {
                const response = await fetch(`${bookingEstimateForm.dataset.estimateUrl}?${query}`, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: estimateRequest.signal,
                });
                const result = await response.json().catch(() => null);

                if (!result) {
                    throw new Error('Estimasi belum dapat dihitung. Silakan coba kembali atau hubungi Admin.');
                }

                if (!response.ok) {
                    const validationMessage = response.status === 429
                        ? 'Terlalu banyak permintaan estimasi. Tunggu sebentar lalu coba lagi.'
                        : Object.values(result.errors || {})[0]?.[0];
                    const error = new Error(validationMessage || 'Estimasi belum dapat dihitung. Periksa kembali jadwal Anda.');
                    error.showWhatsApp = Boolean(result.errors?.service_type) || /hubungi admin/i.test(validationMessage || '');

                    if (error.showWhatsApp) {
                        updateWhatsappLink(bookingEstimateForm.dataset.carName, serviceTypeInput.value);
                    }

                    throw error;
                }

                renderEstimate(result);
            } catch (error) {
                if (error.name === 'AbortError') {
                    return;
                }

                estimateMessage.textContent = '';
                estimateError.textContent = error.name === 'TypeError'
                    ? 'Koneksi terputus. Periksa jaringan Anda lalu coba kembali.'
                    : error.message;
                estimateError.hidden = false;
                estimateDetails.hidden = true;
                whatsappLink.hidden = !error.showWhatsApp;
                showStickyEstimate(estimateError.textContent, Boolean(error.showWhatsApp));
                console.error('Estimasi booking tidak dapat dimuat.', error);
            }
        }, 250);
    };

    [serviceTypeInput, pickupEstimateInput, returnEstimateInput].forEach((input) => {
        input.addEventListener('change', updateEstimate);
    });

    // Estimasi langsung dihitung saat form dimuat (mis. tanggal terisi dari
    // pengajuan sebelumnya), bukan menunggu perubahan tanggal.
    updateEstimate();


    // Draft diperbarui saat isian diubah (debounce), khusus mobil ini dan
    // berumur pendek di server. Kegagalan autosave tidak mengganggu form;
    // isian terakhir tetap diselamatkan server bila submit kena 419/429.
    let draftTimeout;
    let draftAbortController;
    let bookingSubmitting = false;
    const saveDraft = () => {
        if (bookingSubmitting) return;
        window.clearTimeout(draftTimeout);
        draftTimeout = window.setTimeout(() => {
            if (bookingSubmitting) return;
            draftAbortController?.abort();
            draftAbortController = new AbortController();
            const data = new FormData(bookingEstimateForm);
            data.delete('_token');
            data.delete('car_id');
            fetch(bookingEstimateForm.dataset.draftUrl, {
                signal: draftAbortController.signal,
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': bookingEstimateForm.querySelector('input[name="_token"]')?.value || '',
                },
                credentials: 'same-origin',
                body: data,
                keepalive: true,
            }).catch(() => {});
        }, 600);
    };
    bookingEstimateForm.addEventListener('input', saveDraft);
    bookingEstimateForm.addEventListener('change', saveDraft);

    // Cegah klik ganda: tombol kirim nonaktif setelah klik pertama yang valid.
    const bookingSubmitButton = bookingEstimateForm.querySelector('button[type="submit"]');
    const bookingSubmitLabel = bookingSubmitButton?.textContent;
    bookingEstimateForm.addEventListener('submit', () => {
        // Autosave yang masih terbang tidak boleh selesai sesudah submit
        // dan menimpa session/token sukses dengan salinan session lama.
        bookingSubmitting = true;
        window.clearTimeout(draftTimeout);
        draftAbortController?.abort();
        if (bookingSubmitButton) {
            bookingSubmitButton.disabled = true;
            bookingSubmitButton.textContent = 'Mengirim...';
        }
    });

    // Tombol Back/bfcache mengembalikan halaman apa adanya, termasuk tombol
    // "Mengirim..." yang nonaktif. Pulihkan agar form bisa dikirim lagi.
    window.addEventListener('pageshow', () => {
        bookingSubmitting = false;
        if (bookingSubmitButton) {
            bookingSubmitButton.disabled = false;
            if (bookingSubmitLabel) {
                bookingSubmitButton.textContent = bookingSubmitLabel;
            }
        }
    });
}

const pwaInstallButtons = document.querySelectorAll('[data-pwa-install]');
const pwaHelpDialog = document.querySelector('[data-pwa-dialog]');

if (pwaInstallButtons.length > 0) {
    if ('serviceWorker' in navigator) navigator.serviceWorker.register('/admin-service-worker.js', {
        scope: '/admin',
        updateViaCache: 'none',
    }).catch((error) => {
        console.error('Service worker admin tidak dapat didaftarkan.', error);
    });

    let installPrompt;

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        installPrompt = event;
    });

    pwaInstallButtons.forEach((button) => {
        button.addEventListener('click', async () => {
            if (!installPrompt) {
                pwaHelpDialog?.showModal();
                return;
            }
            installPrompt.prompt();
            await installPrompt.userChoice;
            installPrompt = null;
        });
    });

    const markInstalled = () => pwaInstallButtons.forEach((button) => {
        button.textContent = 'Aplikasi terpasang';
        button.disabled = true;
    });
    if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone) {
        markInstalled();
    }
    window.addEventListener('appinstalled', markInstalled);

    pwaHelpDialog?.querySelector('[data-pwa-close]')?.addEventListener('click', () => {
        pwaHelpDialog.close();
    });
}

const pushSettings = document.querySelector('[data-push-settings]');

if (pushSettings) {
    const pushStatus = pushSettings.querySelector('[data-push-status]');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    const encodeApplicationServerKey = (key) => {
        const paddedKey = key + '='.repeat((4 - key.length % 4) % 4);
        const decoded = window.atob(paddedKey.replace(/-/g, '+').replace(/_/g, '/'));

        return Uint8Array.from(decoded, (character) => character.charCodeAt(0));
    };
    const requestJson = async (url, method, body = null) => {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: body === null ? undefined : JSON.stringify(body),
        });
        const result = await response.json().catch(() => ({}));

        if (!response.ok) {
            const validationError = Object.values(result.errors || {})[0]?.[0];
            throw new Error(validationError || result.message || 'Permintaan notifikasi tidak berhasil.');
        }

        return result;
    };
    const showPushError = (error) => {
        pushStatus.textContent = error.message || 'Notifikasi browser tidak dapat diproses.';
        console.error('Pengaturan Web Push gagal.', error);
    };

    pushSettings.querySelector('[data-push-enable]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        button.disabled = true;

        try {
            if (!window.isSecureContext || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
                throw new Error('Browser atau koneksi ini belum mendukung notifikasi push.');
            }

            const permission = Notification.permission === 'granted'
                ? 'granted'
                : await Notification.requestPermission();

            if (permission !== 'granted') {
                throw new Error('Izin notifikasi browser belum diberikan.');
            }

            const registration = await navigator.serviceWorker.ready;
            const subscription = await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: encodeApplicationServerKey(pushSettings.dataset.publicKey),
            });
            const subscriptionData = subscription.toJSON();

            await requestJson(pushSettings.dataset.subscribeUrl, 'POST', {
                endpoint: subscriptionData.endpoint,
                keys: subscriptionData.keys,
                contentEncoding: 'aes128gcm',
                device_name: 'Browser pada perangkat ini',
            });

            pushStatus.textContent = 'Notifikasi berhasil diaktifkan pada perangkat ini.';
            window.location.reload();
        } catch (error) {
            showPushError(error);
        } finally {
            button.disabled = false;
        }
    });

    pushSettings.querySelector('[data-push-test]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        button.disabled = true;

        try {
            const result = await requestJson(pushSettings.dataset.testUrl, 'POST');
            pushStatus.textContent = result.delivered_count > 0
                ? 'Notifikasi uji telah dikirim.'
                : 'Belum ada perangkat yang dapat menerima notifikasi uji.';
        } catch (error) {
            showPushError(error);
        } finally {
            button.disabled = false;
        }
    });

    pushSettings.querySelectorAll('[data-push-remove]').forEach((button) => {
        button.addEventListener('click', async () => {
            button.disabled = true;

            try {
                await requestJson(button.dataset.deleteUrl, 'DELETE');
                button.closest('li')?.remove();
                pushStatus.textContent = 'Perangkat dihapus dari daftar notifikasi.';
            } catch (error) {
                showPushError(error);
                button.disabled = false;
            }
        });
    });
}

const bookingService = document.querySelector('#service_type');
const selfDriveRequirements = document.querySelector('#self-drive-requirements');
const requirementConfirmation = selfDriveRequirements?.querySelector('input[name="requirements_confirmed"]');

if (bookingService && selfDriveRequirements && requirementConfirmation) {
    const updateRequirementVisibility = () => {
        const isSelfDrive = bookingService.value === 'self_drive';
        selfDriveRequirements.hidden = !isSelfDrive;
        requirementConfirmation.required = isSelfDrive;
    };

    bookingService.addEventListener('change', updateRequirementVisibility);
    updateRequirementVisibility();
}

const adminMenuToggle = document.querySelector('[data-admin-menu-toggle]');
const adminSidebar = adminMenuToggle?.closest('.admin-sidebar');

if (adminMenuToggle && adminSidebar) {
    adminMenuToggle.addEventListener('click', () => {
        const isOpen = adminSidebar.classList.toggle('is-open');
        adminMenuToggle.setAttribute('aria-expanded', String(isOpen));
        adminMenuToggle.setAttribute('aria-label', isOpen ? 'Tutup navigasi' : 'Buka navigasi');
    });
}

const reportPeriod = document.querySelector('.report-filters select[name="period"]');
const reportDateFields = document.querySelectorAll('[data-report-date-range]');

if (reportPeriod && reportDateFields.length > 0) {
    const updateReportDateFields = () => {
        const useCustomRange = reportPeriod.value === 'custom';

        reportDateFields.forEach((field) => {
            field.hidden = !useCustomRange;
            field.querySelector('input').disabled = !useCustomRange;
        });
    };

    reportPeriod.addEventListener('change', updateReportDateFields);
    updateReportDateFields();
}

const handleVehicleImageError = (image) => {
    const fallbackSource = image.dataset.fallbackSrc;

    if (fallbackSource && image.dataset.fallbackUsed !== 'true') {
        image.dataset.fallbackUsed = 'true';
        image.src = fallbackSource;

        return;
    }

    const thumbnail = image.closest('[data-gallery-thumbnail]');

    if (thumbnail) {
        thumbnail.hidden = true;

        return;
    }

    image.hidden = true;
    const placeholder = image.parentElement.querySelector('[data-image-placeholder]');

    if (placeholder) {
        placeholder.hidden = false;
    }
};

document.querySelectorAll('[data-vehicle-image]').forEach((image) => {
    image.addEventListener('error', () => handleVehicleImageError(image));

    if (image.complete && image.naturalWidth === 0) {
        handleVehicleImageError(image);
    }
});

document.querySelectorAll('[data-vehicle-gallery]').forEach((gallery) => {
    const mainImage = gallery.querySelector('[data-gallery-main]');

    if (!mainImage) {
        return;
    }

    gallery.querySelectorAll('[data-gallery-thumbnail]').forEach((thumbnail) => {
        thumbnail.addEventListener('click', () => {
            if (mainImage.src === thumbnail.dataset.gallerySrc) {
                return;
            }

            mainImage.classList.add('is-switching');

            window.setTimeout(() => {
                mainImage.src = thumbnail.dataset.gallerySrc;
                mainImage.alt = thumbnail.dataset.galleryAlt;
                mainImage.hidden = false;
                mainImage.dataset.fallbackUsed = 'false';

                if (thumbnail.dataset.galleryFallback) {
                    mainImage.dataset.fallbackSrc = thumbnail.dataset.galleryFallback;
                } else {
                    delete mainImage.dataset.fallbackSrc;
                }

                const placeholder = mainImage.parentElement.querySelector('[data-image-placeholder]');

                if (placeholder) {
                    placeholder.hidden = true;
                }

                mainImage.classList.remove('is-switching');
            }, 120);

            gallery.querySelectorAll('[data-gallery-thumbnail]').forEach((button) => {
                button.setAttribute('aria-pressed', String(button === thumbnail));
            });
        });
    });
});

const mobileMenu = document.querySelector('[data-mobile-menu]');

if (mobileMenu) {
    const mobileMenuSummary = mobileMenu.querySelector('summary');
    const mobileMenuBackdrop = mobileMenu.querySelector('.mobile-menu-backdrop');

    const updateMobileMenuLabel = () => {
        mobileMenuSummary.setAttribute('aria-label', mobileMenu.open ? 'Tutup menu navigasi' : 'Buka menu navigasi');
    };

    const closeMobileMenu = (restoreFocus = false) => {
        if (!mobileMenu.open) {
            return;
        }

        mobileMenu.open = false;

        if (restoreFocus) {
            mobileMenuSummary.focus();
        }
    };

    mobileMenu.addEventListener('toggle', updateMobileMenuLabel);
    mobileMenuBackdrop?.addEventListener('click', () => closeMobileMenu());
    mobileMenu.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => closeMobileMenu());
    });

    document.addEventListener('click', (event) => {
        if (!mobileMenu.contains(event.target)) {
            closeMobileMenu();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeMobileMenu(true);
        }
    });
}

const revealTargets = document.querySelectorAll('[data-reveal]');

if (revealTargets.length > 0 && 'IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const revealObserver = new IntersectionObserver((entries, observer) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                entry.target.classList.remove('reveal-pending');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.12, rootMargin: '0px 0px -24px 0px' });

    revealTargets.forEach((target) => {
        target.classList.add('reveal-pending');
        revealObserver.observe(target);
    });
}

const adminNotificationPanel = document.querySelector('[data-admin-notifications]');

if (adminNotificationPanel) {
    const notificationList = adminNotificationPanel.querySelector('[data-notification-list]');
    const unreadBadges = document.querySelectorAll('[data-unread-badge]');
    const soundToggle = adminNotificationPanel.querySelector('[data-notification-sound-toggle]');
    const testSoundButton = adminNotificationPanel.querySelector('[data-notification-test-sound]'); document.querySelectorAll('[data-notification-sound-toggle], [data-notification-test-sound]').forEach((control) => { if (!adminNotificationPanel.contains(control)) { control.addEventListener(control.type === 'checkbox' ? 'change' : 'click', () => { const panelControl = control.type === 'checkbox' ? soundToggle : testSoundButton; if (control.type === 'checkbox') { panelControl.checked = control.checked; } panelControl.dispatchEvent(new Event(control.type === 'checkbox' ? 'change' : 'click')); }); } });
    const toast = document.querySelector('[data-notification-toast]');
    const toastMessage = toast?.querySelector('[data-notification-toast-message]');
    const toastLink = toast?.querySelector('[data-notification-toast-link]');
    const seenStorageKey = `sp-admin-seen-notifications:${adminNotificationPanel.dataset.userId}`;
    let seenIds = new Set();

    try {
        const savedIds = JSON.parse(window.localStorage.getItem(seenStorageKey) || 'null');
        seenIds = new Set(Array.isArray(savedIds)
            ? savedIds
            : Array.from(notificationList.querySelectorAll('[data-notification-id]'), (item) => item.dataset.notificationId));

        if (savedIds === null) {
            window.localStorage.setItem(seenStorageKey, JSON.stringify(Array.from(seenIds)));
        }

        soundToggle.checked = window.localStorage.getItem('sp-admin-notification-sound') === 'enabled'; document.querySelectorAll('[data-notification-sound-toggle]').forEach((toggle) => { toggle.checked = soundToggle.checked; });
    } catch (error) {
        console.error('Preferensi notifikasi admin tidak dapat dibaca.', error);
    }

    const saveSeenIds = () => {
        seenIds = new Set(Array.from(seenIds).slice(-50));

        try {
            window.localStorage.setItem(seenStorageKey, JSON.stringify(Array.from(seenIds)));
        } catch (error) {
            console.error('Status notifikasi admin tidak dapat disimpan.', error);
        }
    };

    const playNotificationSound = () => {
        const audio = new Audio('/sounds/order-baru.mp3');
        audio.play().catch(() => {});
    };

    const enableNotificationSound = async () => {
        playNotificationSound();
    };

    soundToggle.addEventListener('change', async () => {
        try {
            if (soundToggle.checked) {
                await enableNotificationSound();
                window.localStorage.setItem('sp-admin-notification-sound', 'enabled');
            } else {
                window.localStorage.setItem('sp-admin-notification-sound', 'disabled');
            }
        } catch (error) {
            soundToggle.checked = false;
            console.error('Suara notifikasi admin tidak dapat diaktifkan.', error);
        }
    });

    testSoundButton.addEventListener('click', async () => {
        try {
            await enableNotificationSound();
        } catch (error) {
            console.error('Tes suara notifikasi gagal.', error);
        }
    });

    toast?.querySelector('[data-notification-toast-close]')?.addEventListener('click', () => {
        toast.hidden = true;
    });

    const renderNotification = (notification) => {
        const item = document.createElement('a');
        const title = document.createElement('strong');
        const message = document.createElement('span');
        const time = document.createElement('small');
        const customer = notification.data.customer_name || 'Customer';
        const car = notification.data.car_name || 'kendaraan';

        item.className = `admin-notification-item${notification.read_at ? '' : ' is-unread'}`;
        item.dataset.notificationId = notification.id;
        item.href = notification.url;
        title.textContent = notification.type === 'booking.created' ? 'Booking Baru Masuk!' : 'Pemberitahuan';
        message.textContent = notification.type === 'booking.created'
            ? `${customer} mengajukan booking ${car}.`
            : 'Ada pembaruan operasional.';
        time.textContent = notification.created_at;
        item.append(title, message, time);

        return item;
    };

    const updateNotificationList = (notifications) => {
        notificationList.replaceChildren();

        if (notifications.length === 0) {
            const emptyMessage = document.createElement('p');
            emptyMessage.className = 'admin-notification-empty';
            emptyMessage.textContent = 'Belum ada notifikasi baru.';
            notificationList.append(emptyMessage);

            return;
        }

        notifications.forEach((notification) => {
            notificationList.append(renderNotification(notification));
        });
    };

    const showBookingToast = (notification) => {
        if (!toast || !toastMessage || !toastLink) {
            return;
        }

        toastMessage.textContent = `${notification.data.customer_name || 'Customer'} mengajukan booking ${notification.data.car_name || 'kendaraan'}. ${notification.data.pickup_date || ''}–${notification.data.return_date || ''}`;
        toastLink.href = notification.url;
        toast.hidden = false;

        if (soundToggle.checked) {
            playNotificationSound();
        }
    };

    const pollNotifications = async () => {
        if (document.hidden) {
            return;
        }

        try {
            const response = await fetch(adminNotificationPanel.dataset.pollUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error(`Notifikasi admin gagal dimuat (${response.status}).`);
            }

            const payload = await response.json();
            unreadBadges.forEach((badge) => { badge.textContent = payload.unread_count > 99 ? '99+' : payload.unread_count; badge.hidden = payload.unread_count === 0; });
            
            updateNotificationList(payload.notifications);

            payload.notifications.forEach((notification) => {
                if (seenIds.has(notification.id)) {
                    return;
                }

                seenIds.add(notification.id);
                saveSeenIds();

                if (notification.type === 'booking.created') {
                    showBookingToast(notification);
                }
            });
        } catch (error) {
            console.error('Pemeriksaan notifikasi admin gagal.', error);
        }
    };

    window.setInterval(pollNotifications, 20000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            pollNotifications();
        }
    });
}

// Guard klik ganda form admin: submit kedua diabaikan dan tombol dinonaktifkan
// sampai halaman berganti. Dipulihkan saat Back/bfcache (pageshow).
if (document.body.classList.contains('admin-body')) {
    document.querySelectorAll('form').forEach((form) => {
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') {
            return;
        }

        form.addEventListener('submit', (event) => {
            if (form.dataset.submitting === 'true') {
                event.preventDefault();

                return;
            }

            form.dataset.submitting = 'true';
            const submitButtons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
            // Tunda penonaktifan sesaat agar nilai tombol pengirim tetap ikut.
            window.setTimeout(() => {
                submitButtons.forEach((button) => {
                    button.disabled = true;
                });
            }, 0);
        });
    });

    window.addEventListener('pageshow', () => {
        document.querySelectorAll('form[data-submitting="true"]').forEach((form) => {
            delete form.dataset.submitting;
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((button) => {
                button.disabled = false;
            });
        });
    });
}


document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.dataset.passwordToggle);
    if (!input) return;
    button.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.classList.toggle('is-visible', show);
        button.setAttribute('aria-pressed', String(show));
        button.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Lihat kata sandi');
        button.title = show ? 'Sembunyikan kata sandi' : 'Lihat kata sandi';
        input.focus({ preventScroll: true });
    });
});
