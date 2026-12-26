// $fillLineDefault(event, 'Unit price'): when an item is picked in a line grid,
// put its default price (the chosen <option>'s data-default) into the line's
// empty price field, in the browser, as if typed. Done on the server, the
// default raced with a price the user typed meanwhile and could replace it.
document.addEventListener('alpine:init', () => {
    window.Alpine.magic('fillLineDefault', () => (event, label) => {
        const option = event.target.selectedOptions?.[0];
        const field = event.target.closest('tr')?.querySelector(`input[aria-label="${label}"]`);
        if (!field || !option?.dataset.default || field.value !== '') {
            return;
        }
        field.value = option.dataset.default;
        // wire:model.blur picks the value up on these events.
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
        field.dispatchEvent(new Event('blur'));
    });
});

// $fillLineUnit(event): when an item is picked, choose its usual unit (the option's data-unit)
// in the line's Unit list, in the browser, so picking an item needs no round trip to the server.
document.addEventListener('alpine:init', () => {
    window.Alpine.magic('fillLineUnit', () => (event) => {
        const option = event.target.selectedOptions?.[0];
        const unit = event.target.closest('tr')?.querySelector('select[aria-label="Unit"]');
        if (!unit || !option?.dataset.unit) {
            return;
        }
        unit.value = option.dataset.unit;
        unit.dispatchEvent(new Event('change', { bubbles: true }));
    });
});

// $syncAccepted(el) on a goods receipt line: accepted = received − rejected as the
// user types either one. A hand-typed accepted quantity stays until one of those
// changes again; saving checks that the three agree.
document.addEventListener('alpine:init', () => {
    window.Alpine.magic('syncAccepted', () => (el) => {
        const row = el.closest('tr');
        const value = (label) => row?.querySelector(`input[aria-label="${label}"]`);
        const received = value('Received'), rejected = value('Rejected'), accepted = value('Accepted');
        if (!received || !accepted) {
            return;
        }
        const r = parseFloat(received.value), j = rejected && rejected.value !== '' ? parseFloat(rejected.value) : 0;
        if (Number.isNaN(r) || Number.isNaN(j)) {
            return;
        }
        accepted.value = String(Math.round((r - j) * 10000) / 10000);
        accepted.dispatchEvent(new Event('input', { bubbles: true }));
        accepted.dispatchEvent(new Event('change', { bubbles: true }));
        accepted.dispatchEvent(new Event('blur'));
    });
});
