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
