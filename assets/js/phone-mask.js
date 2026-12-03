/* Real-time standard phone formatting for PMPro checkout & questionnaire form */
(function () {
    'use strict';

    function formatPhoneValue(raw) {
        if (!raw) return '';
        var str = String(raw).trim();
        var hasPlus = str.charAt(0) === '+';
        var digits = str.replace(/\D/g, '');

        if (!digits) {
            return hasPlus ? '+' : '';
        }

        // International E.164 input starting with '+'
        if (hasPlus) {
            // +1 North American (11 digits: +1 (XXX) XXX-XXXX)
            if (digits.charAt(0) === '1') {
                var rest = digits.slice(1, 11);
                if (rest.length === 0) return '+1';
                if (rest.length <= 3) return '+1 (' + rest;
                if (rest.length <= 6) return '+1 (' + rest.slice(0, 3) + ') ' + rest.slice(3);
                return '+1 (' + rest.slice(0, 3) + ') ' + rest.slice(3, 6) + '-' + rest.slice(6, 10);
            }
            // Other international: +XXX XXX XXX XXXX (up to 15 digits)
            var intl = digits.slice(0, 15);
            var cc = intl.slice(0, 3);
            var body = intl.slice(3);
            if (!body) return '+' + cc;
            var groups = body.match(/.{1,3}/g) || [];
            if (groups.length > 3) {
                groups[2] = groups[2] + groups.slice(3).join('');
                groups = groups.slice(0, 3);
            }
            return '+' + cc + ' ' + groups.join(' ');
        }

        // 11-digit North American starting with 1 (without '+')
        if (digits.length === 11 && digits.charAt(0) === '1') {
            return '+1 (' + digits.slice(1, 4) + ') ' + digits.slice(4, 7) + '-' + digits.slice(7, 11);
        }

        // Standard 10-digit format: (XXX) XXX-XXXX
        var d = digits.slice(0, 10);
        if (d.length <= 3) {
            return d.length === 3 ? '(' + d + ') ' : d;
        }
        if (d.length <= 6) {
            return '(' + d.slice(0, 3) + ') ' + d.slice(3);
        }
        return '(' + d.slice(0, 3) + ') ' + d.slice(3, 6) + '-' + d.slice(6, 10);
    }

    function bindPhoneInput(input) {
        if (!input || input.dataset.mmPhoneBound === '1') return;
        input.dataset.mmPhoneBound = '1';

        if (input.value) {
            input.value = formatPhoneValue(input.value);
        }

        input.addEventListener('input', function () {
            var formatted = formatPhoneValue(input.value);
            if (input.value !== formatted) {
                input.value = formatted;
            }
        });

        input.addEventListener('blur', function () {
            if (input.value) {
                input.value = formatPhoneValue(input.value);
            }
        });
    }

    function initPhoneMasks() {
        var selectors = [
            '#mm_phone_number',
            'input[name="form_fields[phone_number]"]',
            'input[data-mm-phone-mask="1"]'
        ];
        var nodes = document.querySelectorAll(selectors.join(','));
        for (var i = 0; i < nodes.length; i++) {
            bindPhoneInput(nodes[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPhoneMasks);
    } else {
        initPhoneMasks();
    }

    window.mmFormatPhoneValue = formatPhoneValue;
    window.mmInitPhoneMasks = initPhoneMasks;
})();
