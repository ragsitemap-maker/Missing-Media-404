/* A finite, serial admin runner. No frontend or scheduled work. */
(function () {
    'use strict';
    document.querySelectorAll('.mm404-selection').forEach(function (form) {
        var all = form.querySelector('[data-mm404-select-all]');
        var boxes = Array.from(form.querySelectorAll('input[name="ids[]"]'));
        var submit = form.querySelector('input[type="submit"], button[type="submit"]');
        function selection() {
            var checked = boxes.filter(function (box) { return box.checked; }).length;
            if (all) { all.checked = boxes.length > 0 && checked === boxes.length; all.indeterminate = checked > 0 && checked < boxes.length; all.disabled = !boxes.length; }
            if (submit) submit.disabled = !checked;
        }
        if (all) all.addEventListener('change', function () { boxes.forEach(function (box) { box.checked = all.checked; }); selection(); });
        boxes.forEach(function (box) { box.addEventListener('change', selection); });
        selection();
    });
    if (typeof mm404Scan === 'undefined' || mm404Scan.state.status !== 'running') return;
    var config = mm404Scan, active = false;
    var button = document.getElementById('mm404-resume');
    var status = document.getElementById('mm404-status');
    function update(state) {
        ['scanned', 'missing_pages', 'missing_references', 'warning_pages'].forEach(function (key) {
            var element = document.getElementById('mm404-' + key);
            if (element) element.textContent = Number(state[key]).toLocaleString();
        });
        var progress = document.getElementById('mm404-progress');
        if (progress) { progress.max = Math.max(1, state.total, state.scanned); progress.value = state.scanned; }
    }
    async function run() {
        if (active) return;
        active = true;
        if (button) button.disabled = true;
        status.textContent = config.running;
        try {
            while (active) {
                var body = new URLSearchParams({action: 'missing_media_404_scan_step', _wpnonce: config.nonce, job: config.state.job});
                var response = await fetch(config.endpoint, {method: 'POST', credentials: 'same-origin', body: body});
                var result = await response.json();
                if (!response.ok || !result.success) throw new Error('Scan paused');
                update(result.data);
                if (result.data.status !== 'running') { active = false; window.location.replace(config.url); return; }
                await new Promise(function (resolve) { setTimeout(resolve, 250); });
            }
        } catch (error) {
            active = false;
            status.textContent = config.failed;
            if (button) button.disabled = false;
        }
    }
    if (button) button.addEventListener('click', run);
    window.addEventListener('pagehide', function () { active = false; });
    if (config.auto) run();
}());
