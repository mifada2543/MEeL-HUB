(function () {
    'use strict';

    var trigger = document.getElementById('repair-request-trigger');
    if (!trigger || typeof trigger.addEventListener !== 'function') return;

    var form = trigger.form || document.getElementById('repair-request-form');
    if (!form) return;

    var title = 'Ingin lanjutkan permintaan perbaikan ke admin?';
    var countdownMs = 5000;
    var yellow = '#facc15';

    function ensureStyles() {
        if (document.getElementById('repair-request-confirmation-style')) return;
        var style = document.createElement('style');
        style.id = 'repair-request-confirmation-style';
        style.textContent = [
            '.swal2-cancel.repair-cancel-countdown { position: relative; overflow: hidden; }',
            '.repair-cancel-seconds { margin-left: 6px; font-size: .9em; opacity: .8; }',
            '.repair-cancel-progress {',
            '  position: absolute; left: 0; right: 0; bottom: 0; height: 3px;',
            '  background: ' + yellow + '; transform: scaleX(1); transform-origin: left center;',
            '  pointer-events: none;',
            '}',
            '.swal2-confirm.repair-confirm-yellow { color: #111 !important; }'
        ].join('\n');
        document.head.appendChild(style);
    }

    function submitConfirmedRequest() {
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit(trigger);
            return;
        }
        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'request_video_repair';
        hidden.value = '1';
        form.appendChild(hidden);
        form.submit();
    }

    function requestConfirmation() {
        if (typeof window.Swal === 'undefined') {
            if (window.confirm(title)) submitConfirmedRequest();
            return;
        }

        ensureStyles();
        var countdownTimer = null;
        var progressFrame = null;
        var seconds = null;
        var progress = null;

        window.Swal.fire({
            title: title,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Iya',
            cancelButtonText: 'Batal',
            confirmButtonColor: yellow,
            cancelButtonColor: '#374151',
            background: '#141820',
            color: '#ffffff',
            reverseButtons: true,
            timer: countdownMs,
            timerProgressBar: false,
            customClass: {
                popup: 'repair-request-popup',
                confirmButton: 'repair-confirm-yellow'
            },
            didOpen: function () {
                var cancelButton = window.Swal.getCancelButton ? window.Swal.getCancelButton() : null;
                var confirmButton = window.Swal.getConfirmButton ? window.Swal.getConfirmButton() : null;
                if (confirmButton) confirmButton.style.color = '#111';
                if (!cancelButton) return;

                cancelButton.classList.add('repair-cancel-countdown');
                seconds = document.createElement('span');
                seconds.className = 'repair-cancel-seconds';
                seconds.setAttribute('aria-hidden', 'true');
                seconds.textContent = '5s';
                progress = document.createElement('span');
                progress.className = 'repair-cancel-progress';
                progress.setAttribute('aria-hidden', 'true');
                cancelButton.appendChild(seconds);
                cancelButton.appendChild(progress);

                countdownTimer = window.setInterval(function () {
                    var left = window.Swal.getTimerLeft ? window.Swal.getTimerLeft() : countdownMs;
                    seconds.textContent = Math.max(0, Math.ceil(left / 1000)) + 's';
                    if (left <= 0 && countdownTimer) {
                        window.clearInterval(countdownTimer);
                        countdownTimer = null;
                    }
                }, 100);

                progress.style.transition = 'none';
                progress.style.transform = 'scaleX(1)';
                progressFrame = window.requestAnimationFrame(function () {
                    if (!progress) return;
                    progress.style.transition = 'transform ' + (countdownMs / 1000) + 's linear';
                    progress.style.transform = 'scaleX(0)';
                });
            },
            willClose: function () {
                if (countdownTimer) window.clearInterval(countdownTimer);
                if (progressFrame) window.cancelAnimationFrame(progressFrame);
                countdownTimer = null;
                progressFrame = null;
                seconds = null;
                progress = null;
            }
        }).then(function (result) {
            // Batal, Escape, outside-click, timer, or no choice never submits; only Iya does.
            if (result && result.isConfirmed) submitConfirmedRequest();
        });
    }

    trigger.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        requestConfirmation();
    });
})();
