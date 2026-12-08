(function () {
    'use strict';

    var documentElement = document.documentElement;
    if (documentElement.dataset.respUserTabScript === '1') {
        return;
    }
    documentElement.dataset.respUserTabScript = '1';

    function initializeTooltips(container) {
        if (typeof bootstrap === 'undefined' || !container) {
            return;
        }

        var elements = [];
        if (container.nodeType === Node.ELEMENT_NODE && container.matches('[data-bs-toggle="tooltip"]')) {
            elements.push(container);
        }
        if (typeof container.querySelectorAll === 'function') {
            elements = elements.concat(Array.prototype.slice.call(
                container.querySelectorAll('[data-bs-toggle="tooltip"]')
            ));
        }

        elements.forEach(function (element) {
            if (!element.dataset.tooltipInit) {
                new bootstrap.Tooltip(element);
                element.dataset.tooltipInit = '1';
            }
        });
    }

    function observeUserTabContent() {
        initializeTooltips(document);
        var observer = new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                mutation.addedNodes.forEach(function (node) {
                    if (node.nodeType === Node.ELEMENT_NODE || node.nodeType === Node.DOCUMENT_FRAGMENT_NODE) {
                        initializeTooltips(node);
                    }
                });
            });
        });
        observer.observe(document.documentElement, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', observeUserTabContent, { once: true });
    } else {
        observeUserTabContent();
    }

    // Delegated listeners are registered on the parent document, before GLPI
    // loads the User tab fragment through AJAX.
    document.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target : null;
        if (!target) {
            return;
        }

        var sendButton = target.closest('[data-resp-send="1"]');
        if (sendButton) {
            var modal = document.getElementById(sendButton.dataset.respModalId);
            var warning = document.getElementById(sendButton.dataset.respWarningId);
            var form = document.getElementById(sendButton.dataset.respFormId);
            if (!modal || !warning || !form) {
                return;
            }

            var checks = modal.querySelectorAll('.resp-type-check:checked');
            if (checks.length === 0) {
                warning.classList.remove('d-none');
                return;
            }

            warning.classList.add('d-none');
            sendButton.disabled = true;
            var icon = sendButton.querySelector('i');
            if (icon) {
                icon.className = 'spinner-border spinner-border-sm me-1';
                icon.setAttribute('role', 'status');
            }

            [
                ['send_computers', sendButton.dataset.respHiddenComputersId],
                ['send_printers', sendButton.dataset.respHiddenPrintersId],
                ['send_phones', sendButton.dataset.respHiddenPhonesId]
            ].forEach(function (entry) {
                var hidden = document.getElementById(entry[1]);
                var selected = modal.querySelector('[name="' + entry[0] + '"]:checked');
                if (hidden) {
                    hidden.value = selected ? '1' : '';
                }
            });

            form.submit();
            return;
        }

        var pdfButton = target.closest('[data-resp-pdf-btn="1"]');
        if (!pdfButton || pdfButton.dataset.respPending === '1') {
            return;
        }

        var pdfIcon = pdfButton.querySelector('i');
        var originalIconClass = pdfIcon ? pdfIcon.className : '';
        if (pdfIcon) {
            pdfIcon.className = 'spinner-border spinner-border-sm me-2';
        }
        pdfButton.classList.add('disabled');
        pdfButton.setAttribute('aria-disabled', 'true');
        pdfButton.dataset.respPending = '1';

        window.setTimeout(function () {
            pdfButton.classList.remove('disabled');
            pdfButton.removeAttribute('aria-disabled');
            delete pdfButton.dataset.respPending;
            if (pdfIcon) {
                pdfIcon.className = originalIconClass;
            }
        }, 5000);
    });

    // PDF forms use target="_blank", so refresh the source tab after its POST
    // to obtain fresh single-use GLPI 11 CSRF tokens for the next request.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('form[data-resp-pdf-form="1"]')) {
            return;
        }

        if (form.dataset.respSubmitting === '1') {
            return;
        }

        form.dataset.respSubmitting = '1';
        var button = form.querySelector('button[type="submit"]');
        if (button) {
            button.disabled = true;
        }

        window.setTimeout(function () {
            window.location.reload();
        }, 500);
    });
})();
