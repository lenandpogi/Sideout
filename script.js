document.documentElement.classList.remove('no-js');

document.addEventListener('DOMContentLoaded', function () {
    var toggle = document.querySelector('[data-toggle="menu"]');
    if (toggle) {
        toggle.hidden = false;
        toggle.addEventListener('click', function () {
            document.querySelector('.bar').classList.toggle('open');
        });
    }

    document.querySelectorAll('form[data-ask]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-ask'))) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-print]').forEach(function (button) {
        button.addEventListener('click', function () {
            window.print();
        });
    });

    document.querySelectorAll('form[data-auto]').forEach(function (form) {
        form.querySelectorAll('select, input[type="date"], input[type="checkbox"]').forEach(function (field) {
            field.addEventListener('change', function () {
                form.submit();
            });
        });
    });

    var joinForm = document.querySelector('form[data-fee]');
    if (joinForm) {
        var spotsBox = joinForm.querySelector('[name="spots"]');
        var totalLine = joinForm.querySelector('[data-total]');
        var fee = parseFloat(joinForm.getAttribute('data-fee'));
        var showGuests = function () {
            var spots = parseInt(spotsBox.value, 10);
            joinForm.querySelectorAll('[data-guest]').forEach(function (box) {
                box.hidden = parseInt(box.getAttribute('data-guest'), 10) >= spots;
            });
            totalLine.textContent = '₱' + (spots * fee).toLocaleString('en-PH') + ' to pay at the desk';
        };
        spotsBox.addEventListener('change', showGuests);
        showGuests();
    }

    var saved = sessionStorage.getItem('keepScroll');
    if (saved) {
        sessionStorage.removeItem('keepScroll');
        var parts = saved.split('|');
        if (parts[0] === location.pathname) {
            window.scrollTo(0, parseInt(parts[1], 10));
        }
    }
    var remember = function () {
        sessionStorage.setItem('keepScroll', location.pathname + '|' + Math.round(window.scrollY));
    };
    document.querySelectorAll('[data-keep-scroll]').forEach(function (box) {
        if (box.tagName === 'FORM') {
            box.addEventListener('submit', remember);
        } else {
            box.querySelectorAll('a').forEach(function (link) {
                link.addEventListener('click', remember);
            });
        }
    });
});
