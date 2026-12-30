{{-- One booking script for every booking screen: the step by step page, and the one-sheet screen of the Repair counter and Work list ($sheet). --}}
<script>
(() => {
    'use strict';
    // The one-sheet screen shows everything at once and leaves out the step buttons and summaries: a spare, unseen element stands in for those.
    const sheet = @json($sheet ?? null);
    const spare = {};
    const $ = id => document.getElementById(id) || (sheet ? (spare[id] ||= document.createElement('div')) : null);
    const form = $('booking');
    if (!form?.id) return;
    const csrf = @json(csrf_token());
    const searchUrl = @json(route('ra.repair_services.search'));
    const saveUrl = @json(route('ra.repair_services.create'));
    const allModes = @json($modes);
    const modeNames = @json($names);
    const deviceTypes = @json($deviceTypes);
    const deviceBrands = @json($deviceBrands);
    const deviceModels = @json($deviceModels);
    const repairTypes = @json($repairTypes);
    const technicians = @json($bookingTechnicians);
    const restoredServices = @json($restoredServices ?? []);
    const prefill = @json($prefill ?? null);
    const initialErrors = @json($errors->messages());
    const initialMode = @json($bookingInitialMode);
    const initialTechnician = @json($bookingInitialTechnician);
    const search = $('repair-search');
    const closeIcon = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" stroke-linecap="round"/></svg>';
    const searchIcon = '<svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4" stroke-linecap="round"/></svg>';
    const state = {step:1, selected:[], results:[], query:'', matchedModel:null, searchSequence:0, searchController:null, searchTimer:null, submitting:false, completed:false, savingRepair:false, customerMatches:[], errors:{}};
    const disabledBeforeSubmit = new Map();
    const money = pence => '£' + (Number(pence) / 100).toLocaleString('en-GB', {minimumFractionDigits:2, maximumFractionDigits:2});
    const pricePence = price => {
        const value = String(price).trim();
        if (!/^\d{1,8}(\.\d{1,2})?$/.test(value)) return null;
        const parts = value.split('.');
        return Number(parts[0]) * 100 + Number((parts[1] || '').padEnd(2, '0'));
    };
    const deviceTitle = item => {
        const model = String(item.device_model || '').trim();
        const brand = String(item.device_brand || '').trim();
        return (brand && !model.toLowerCase().startsWith(brand.toLowerCase()) ? brand + ' ' : '') + model;
    };
    const identity = item => {
        if (item.device_identity) return String(item.device_identity);
        if (Number(item.device_id)) return 'model:' + Number(item.device_id);
        return 'legacy:' + String(item.device_brand || '').trim().toLowerCase() + '|' + String(item.device_model || '').trim().toLowerCase();
    };
    const normalizeService = item => ({
        ...item,
        id:Number(item.id || item.service_id),
        device_id:item.device_id ? Number(item.device_id) : null,
        repair_name:String(item.repair_name || 'Repair'),
        repair_price:item.repair_price !== undefined && item.repair_price !== null ? String(item.repair_price) : (Number(item.price_pence || 0) / 100).toFixed(2)
    });
    const currentBranch = () => form.querySelector('input[name="branch_id"]:checked');
    const announce = text => { $('booking-live').textContent = text; };
    const element = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const setChoiceError = text => {
        $('repair-choice-error').textContent = text || '';
        $('repair-choice-error').hidden = !text;
    };
    function emptyResults(title, description, retry) {
        const results = $('repair-results');
        results.hidden = false;
        results.replaceChildren();
        const empty = element('div', 'rb-empty-search');
        const icon = element('div', 'rb-empty-icon');
        icon.innerHTML = searchIcon;
        empty.append(icon, element('strong', '', title));
        if (description) empty.append(element('p', '', description));
        if (retry) {
            const button = element('button', 'rb-add-repair', 'Try again');
            button.type = 'button';
            button.style.marginTop = '12px';
            button.addEventListener('click', () => queueSearch(true));
            empty.append(button);
        }
        results.append(empty);
    }
    function showSearchPrompt() {
        $('repair-results').hidden = true;
        $('repair-results').replaceChildren();
    }
    function cancelSearch() {
        clearTimeout(state.searchTimer);
        state.searchSequence++;
        if (state.searchController) state.searchController.abort();
        state.searchController = null;
        state.matchedModel = null;
        $('repair-results').removeAttribute('aria-busy');
    }
    function clearSearch(focus = true) {
        cancelSearch();
        search.value = '';
        state.query = '';
        state.results = [];
        $('clear-search').hidden = true;
        showSearchPrompt();
        if (focus) search.focus();
    }
    function renderResults() {
        const results = $('repair-results');
        results.replaceChildren();
        if (!state.results.length) {
            emptyResults('No repairs found', sheet && state.selected.length ? 'This booking is for ' + deviceTitle(state.selected[0]) + '. Take it off the slip to book another device.' : 'Try another device or repair name.');
            return;
        }
        if (sheet) {
            for (const service of state.results) {
                const on = state.selected.some(item => item.id === Number(service.id));
                const button = element('button', 'bk-part' + (on ? ' on' : ''));
                button.type = 'button';
                button.setAttribute('aria-pressed', String(on));
                const words = element('span', 'bk-name', deviceTitle(service));
                words.append(element('small', '', service.repair_name));
                button.append(element('i'), words, element('b', '', Number(service.price_pence) ? money(service.price_pence) : 'No price'));
                button.addEventListener('click', () => {
                    if (state.selected.some(item => item.id === Number(service.id))) removeService(Number(service.id));
                    else addService(service);
                    [...results.querySelectorAll('.bk-part')][state.results.indexOf(service)]?.focus({preventScroll:true});
                });
                results.append(button);
            }
            return;
        }
        for (const service of state.results) {
            const added = state.selected.some(item => item.id === Number(service.id));
            const button = element('button', 'rb-result' + (added ? ' is-added' : ''));
            button.type = 'button';
            button.disabled = added || state.submitting;
            const info = element('span', 'rb-result-info');
            info.append(element('span', 'rb-result-name', service.repair_name), element('span', 'rb-result-model', deviceTitle(service) + (service.device_type ? ' · ' + service.device_type : '')));
            button.append(info, element('span', 'rb-result-price', money(service.price_pence)), element('span', 'rb-result-add', added ? 'Added' : '+'));
            button.setAttribute('aria-label', (added ? 'Already added: ' : 'Add ') + service.repair_name + ', ' + deviceTitle(service) + ', ' + money(service.price_pence));
            button.addEventListener('click', () => addService(service));
            results.append(button);
        }
    }
    function queueSearch(immediate = false) {
        cancelSearch();
        setChoiceError('');
        state.query = search.value.trim();
        state.results = [];
        $('clear-search').hidden = !search.value;
        if (state.query.length < 2) {
            showSearchPrompt();
            return;
        }
        emptyResults('Searching repairs…');
        const sequence = state.searchSequence;
        const query = state.query;
        const anchor = state.selected[0]?.id;
        state.searchTimer = setTimeout(() => lookup(query, sequence, anchor), immediate ? 0 : 220);
    }
    async function lookup(query, sequence, anchor) {
        const controller = new AbortController();
        state.searchController = controller;
        $('repair-results').setAttribute('aria-busy', 'true');
        const url = searchUrl + '?q=' + encodeURIComponent(query) + (anchor ? '&device_service_id=' + encodeURIComponent(anchor) : '');
        try {
            const response = await fetch(url, {credentials:'same-origin', headers:{Accept:'application/json'}, signal:controller.signal});
            if (!response.ok) throw new Error('Search unavailable');
            const data = await response.json();
            if (sequence !== state.searchSequence || search.value.trim() !== query) return;
            state.results = Array.isArray(data.services) ? data.services : [];
            state.matchedModel = data.model || null;
            renderResults();
            announce(state.results.length + (state.results.length === 1 ? ' repair found.' : ' repairs found.'));
        } catch (error) {
            if (error.name === 'AbortError' || sequence !== state.searchSequence) return;
            emptyResults('Search is unavailable', 'Please try again in a moment.', true);
        } finally {
            if (sequence === state.searchSequence) {
                state.searchController = null;
                $('repair-results').removeAttribute('aria-busy');
            }
        }
    }
    function addService(raw) {
        const service = normalizeService(raw);
        if (!service.id || state.submitting) return false;
        if (state.selected.some(item => item.id === service.id)) {
            announce('This repair is already added.');
            return false;
        }
        if (state.selected.length >= 20) {
            setChoiceError('You can add up to 20 repairs to one booking.');
            return false;
        }
        if (state.selected.length && identity(state.selected[0]) !== identity(service)) {
            setChoiceError('This booking is for ' + deviceTitle(state.selected[0]) + '. Add repairs for the same device, or remove the selected repairs to change device.');
            return false;
        }
        state.selected.push(service);
        setChoiceError('');
        clearErrors();
        renderSelected();
        if (sheet) { setStep(3, false); renderResults(); }
        else clearSearch();
        announce(service.repair_name + ' added. ' + state.selected.length + ' repairs selected.');
        return true;
    }
    function removeService(id) {
        if (state.submitting) return;
        const service = state.selected.find(item => item.id === id);
        state.selected = state.selected.filter(item => item.id !== id);
        setChoiceError('');
        clearErrors();
        renderSelected();
        if (sheet) {
            if (state.results.length) renderResults();
            else if (search.value.trim()) queueSearch(true);
            else showSearchPrompt();
        } else if (!state.selected.length) {
            clearSearch(false);
            setSummaryOpen(false);
        } else if (search.value.trim()) queueSearch(true);
        else showSearchPrompt();
        if (!state.selected.length && state.step !== 1) setStep(1);
        announce((service ? service.repair_name : 'Repair') + ' removed.');
    }
    function renderSelected() {
        const list = $('selected-repairs');
        const prices = $('repair-prices');
        list.replaceChildren();
        prices.replaceChildren();
        const chips = $('inline-repairs');
        chips.replaceChildren();
        $('customer-lookup').hidden = !state.selected.length;
        $('repair-count').textContent = String(state.selected.length);
        $('selected-empty').hidden = state.selected.length > 0;
        list.hidden = !state.selected.length;
        $('selected-device').hidden = !state.selected.length;
        $('selected-device-name').textContent = state.selected.length ? deviceTitle(state.selected[0]) : '';
        $('search-description').textContent = state.selected.length ? 'Repairs for ' + deviceTitle(state.selected[0]) : 'Search by device model or repair.';
        if (!sheet) search.placeholder = state.selected.length ? 'Search another repair, e.g. battery…' : 'Search device or repair…';
        for (const [index, item] of state.selected.entries()) {
            const row = element('li', 'rb-selected-item');
            const info = element('div', 'rb-selected-info');
            const amount = pricePence(item.repair_price);
            const selectedPrice = element('span', 'rb-selected-price', amount === null ? 'Check price' : money(amount));
            selectedPrice.id = 'selected-price-' + item.id;
            info.append(element('span', 'rb-selected-name', item.repair_name), selectedPrice);
            const remove = element('button', 'rb-icon-button');
            remove.type = 'button';
            remove.innerHTML = closeIcon;
            remove.setAttribute('aria-label', 'Remove ' + item.repair_name);
            remove.addEventListener('click', () => removeService(item.id));
            row.append(info, remove);
            list.append(row);
            const chip = element('span', 'rb-chip');
            const fullName = [deviceTitle(item), item.repair_name].filter(Boolean).join(' — ');
            chip.append(element('span', 'rb-chip-label', fullName));
            const removeChip = element('button', 'rb-icon-button', '×');
            removeChip.type = 'button';
            removeChip.setAttribute('aria-label', 'Remove ' + fullName + ' from search');
            removeChip.addEventListener('click', () => { removeService(item.id); search.focus(); });
            chip.append(removeChip);
            chips.append(chip);
            const priceRow = element('div', 'rb-price-row');
            const label = element('label', 'rb-price-name', item.repair_name);
            label.htmlFor = 'repair-price-' + item.id;
            const wrapper = element('div', 'rb-money-input');
            const symbol = element('span', '', '£');
            symbol.setAttribute('aria-hidden', 'true');
            const input = element('input');
            input.id = 'repair-price-' + item.id;
            input.name = 'services[' + index + '][repair_price]';
            input.inputMode = 'decimal';
            input.maxLength = 11;
            input.required = true;
            input.value = item.repair_price;
            input.setAttribute('aria-label', item.repair_name + ' price in pounds');
            input.addEventListener('input', () => {
                item.repair_price = input.value;
                input.removeAttribute('aria-invalid');
                renderTotals();
            });
            input.addEventListener('blur', () => {
                const pence = pricePence(input.value);
                if (pence !== null) {
                    item.repair_price = (pence / 100).toFixed(2);
                    input.value = item.repair_price;
                }
                renderTotals();
            });
            wrapper.append(symbol, input);
            priceRow.append(label, wrapper);
            if (sheet) {
                label.textContent = deviceTitle(item) + ', ' + item.repair_name;
                const off = element('button', 'bk-off', '×');
                off.type = 'button';
                off.setAttribute('aria-label', 'Take off ' + item.repair_name);
                off.addEventListener('click', () => removeService(item.id));
                priceRow.append(off);
            }
            prices.append(priceRow);
        }
        renderTotals();
        updateControls();
        if (sheet) together();
    }
    // Repairs this shop really has booked together before; nothing is suggested without that.
    const known = {};
    async function together() {
        const box = $('bk-together'), first = state.selected[0];
        box.hidden = true;
        if (!first) return;
        try {
            known[first.id] ||= await (await fetch(searchUrl + '?together=' + first.id, {credentials:'same-origin', headers:{Accept:'application/json'}})).json();
        } catch (error) { return; }
        if (state.selected[0] !== first) return;
        const more = (known[first.id].services || []).filter(item => !state.selected.some(chosen => chosen.id === Number(item.id)));
        box.replaceChildren(element('span', '', 'Often done together'), ...more.map(item => {
            const button = element('button', '', item.repair_name + ', add ' + money(item.price_pence));
            button.type = 'button';
            button.addEventListener('click', () => addService(item));
            return button;
        }));
        box.hidden = !more.length;
    }
    function renderTotals() {
        let subtotal = 0;
        for (const item of state.selected) {
            const price = pricePence(item.repair_price);
            const label = $('selected-price-' + item.id);
            if (label) label.textContent = price === null ? 'Check price' : money(price);
            if (price === null) subtotal = null;
            else if (subtotal !== null) subtotal += price;
        }
        const mode = allModes.find(item => String(item.ra_branch_id) === String(currentBranch()?.value) && item.mode === $('repair-mode').value);
        const fee = state.selected.length && mode ? Number(mode.charge_pence) : 0;
        const total = subtotal === null ? '—' : money(subtotal + fee);
        $('repair-subtotal').textContent = subtotal === null ? '—' : money(subtotal);
        $('method-charge').textContent = money(fee);
        ['summary-total', 'footer-total', 'mobile-total'].forEach(id => { $(id).textContent = total; });
    }
    function renderModes(preferred) {
        const select = $('repair-mode');
        const previous = preferred !== undefined ? String(preferred) : select.value;
        const modes = allModes.filter(item => String(item.ra_branch_id) === String(currentBranch()?.value));
        select.replaceChildren();
        for (const mode of modes) {
            const option = element('option', '', (modeNames[mode.mode] || mode.mode) + '  +' + money(mode.charge_pence));
            option.value = mode.mode;
            select.append(option);
        }
        if (!modes.length) {
            const option = element('option', '', 'No repair method available');
            option.value = '';
            select.append(option);
        } else if (modes.some(mode => mode.mode === previous)) select.value = previous;
        $('method-error').hidden = modes.length > 0;
        renderTotals();
    }
    function renderTechnicians(preferred) {
        const field = $('technician');
        if (!field) return;
        const branch = Number(currentBranch()?.value);
        const choices = [{id:'', name:'Unassigned queue'}, ...technicians.filter(item => Array.isArray(item.branch_ids) && item.branch_ids.some(id => Number(id) === branch))];
        const requested = String(preferred ?? field.value);
        if (sheet && field.tagName === 'SELECT') {
            field.replaceChildren(...choices.map(item => new Option(item.id ? item.name : 'Nobody yet', item.id)));
            field.value = choices.some(item => String(item.id) === requested) ? requested : '';
            return;
        }
        field.value = choices.some(item => String(item.id) === requested) ? requested : '';
        const cards = $('technician-cards');
        cards.replaceChildren();
        for (const item of choices) {
            const card = element('button', 'rb-technician', item.name);
            card.type = 'button';
            card.dataset.technician = String(item.id);
            card.setAttribute('aria-pressed', String(card.dataset.technician === field.value));
            card.addEventListener('click', () => {
                field.value = card.dataset.technician;
                for (const option of cards.children) option.setAttribute('aria-pressed', String(option === card));
                clearErrors();
            });
            cards.append(card);
        }
    }
    function updateReview() {
        $('review-branch').textContent = currentBranch()?.dataset.branchName || 'Choose a branch';
        $('review-customer').textContent = $('customer-name').value.trim() || (walkIn ? 'Walk-in customer' : 'Customer details needed');
        $('mail-options').hidden = !$('customer-email').value.trim();
    }
    function updateControls() {
        $('booking-back').hidden = state.step === 1;
        $('booking-next').hidden = state.step === 3;
        $('book-btn').hidden = state.step !== 3;
        $('booking-next').disabled = state.submitting || (state.step === 1 && !state.selected.length);
        $('booking-back').disabled = state.submitting;
        const found = form.elements.found_by, foundContact = form.elements.found_contact;
        $('book-btn').disabled = state.submitting || (!sheet && !state.selected.length) || !!(found && !found.value && !foundContact.value);
        $('footer-total-label').textContent = state.step === 3 ? 'Booking total' : 'Estimated total';
        form.querySelectorAll('[data-step-to]').forEach(button => {
            button.disabled = state.submitting;
            if (!button.classList.contains('rb-step-tab')) return;
            const number = Number(button.dataset.stepTo);
            if (number === state.step) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
            button.classList.toggle('is-complete', number < state.step);
            button.querySelector('.rb-step-number').textContent = number < state.step ? '✓' : String(number);
        });
    }
    function setStep(step, focus = true) {
        if (sheet) step = 3;
        state.step = step;
        setSummaryOpen(false);
        for (let number = 1; number <= 3; number++) $('rb-step-' + number).hidden = step !== number;
        updateReview();
        updateControls();
        $('rb-stage').scrollTop = 0;
        if (focus) $('rb-heading-' + step).focus({preventScroll:true});
    }
    function fieldTarget(key) {
        if (key === 'service_id' || /^services(\.\d+(\.service_id)?)?$/.test(key)) return search;
        const price = key.match(/^services\.(\d+)\.repair_price$/);
        if (price) return state.selected[Number(price[1])] ? $('repair-price-' + state.selected[Number(price[1])].id) : null;
        if (key === 'repair_price') return state.selected.length ? $('repair-price-' + state.selected[0].id) : null;
        if (key === 'branch_id') return form.querySelector('input[name="branch_id"]');
        return form.querySelector('[name="' + key.replace(/[^a-zA-Z0-9_]/g, '') + '"]');
    }
    function fieldStep(key) {
        if (key === 'service_id' || /^services(\.\d+(\.service_id)?)?$/.test(key)) return 1;
        if (/^(customer|branch_id|booking_email_receipt|repair_status_consent)/.test(key)) return 2;
        return 3;
    }
    function clearErrors() {
        state.errors = {};
        $('booking-errors').hidden = true;
        $('booking-errors').replaceChildren();
        form.querySelectorAll('[aria-invalid]').forEach(input => input.removeAttribute('aria-invalid'));
    }
    function showErrors(errors, message) {
        clearErrors();
        state.errors = errors || {};
        const keys = Object.keys(state.errors);
        const messages = Object.values(state.errors).flat().filter(Boolean);
        const list = element('ul');
        (messages.length ? [...new Set(messages)] : [message || 'Please check the booking details.']).forEach(text => list.append(element('li', '', text)));
        $('booking-errors').append(list);
        $('booking-errors').hidden = false;
        keys.forEach(key => fieldTarget(key)?.setAttribute('aria-invalid', 'true'));
        const nextStep = keys.length ? Math.min(...keys.map(fieldStep)) : state.step;
        setStep(nextStep, false);
        const firstKey = keys.find(key => fieldStep(key) === nextStep);
        const target = firstKey ? fieldTarget(firstKey) : null;
        if (target && target.type !== 'hidden') target.focus();
        else $('booking-errors').focus({preventScroll:true});
    }
    function validateStep(step) {
        const errors = {};
        if (step === 1 && !state.selected.length) errors.services = [sheet ? 'Pick a repair first.' : 'Add at least one repair to continue.'];
        if (step === 2) {
            if (!currentBranch()) errors.branch_id = ['Choose a branch.'];
            if (!walkIn && !$('customer-name').value.trim() && !$('customer-id').value) errors.customer_name = ['Choose an existing customer, enter a name, or press Walk-in customer.'];
            const email = $('customer-email');
            if (email.value && !email.validity.valid) errors.customer_email = ['Enter a valid email address.'];
            if ($('booking-status-email').checked && !email.value.trim()) errors.customer_email = ['Add an email address for repair status updates.'];
        }
        if (step === 3) {
            if ($('due-time')?.value && !$('due-date')?.value) errors.due_date = ['Choose the day as well as the time.'];
            state.selected.forEach((item, index) => {
                if (pricePence(item.repair_price) === null) errors['services.' + index + '.repair_price'] = ['Enter a valid price for ' + item.repair_name + '.'];
            });
            if (!$('repair-mode').value) errors.fulfilment_mode = ['Choose a branch with an active repair method.'];
        }
        if (Object.keys(errors).length) { showErrors(errors); return false; }
        return true;
    }
    function goToStep(step) {
        if (state.submitting) return;
        if (step > state.step) {
            for (let check = 1; check < step; check++) if (!validateStep(check)) return;
        }
        clearErrors();
        setStep(step);
    }
    // A customer who gives no details. Typing a name or picking someone turns it off again.
    let walkIn = false;
    function setWalkIn(on) {
        walkIn = on;
        form.querySelectorAll('[data-walk-in]').forEach(button => button.setAttribute('aria-pressed', String(on)));
        $('customer-name').required = !on;
        $('customer-name').placeholder = on ? 'Walk-in customer' : namePlaceholder;
        updateReview();
    }
    const namePlaceholder = $('customer-name').placeholder;
    form.querySelectorAll('[data-walk-in]').forEach(button => button.addEventListener('click', () => {
        const on = !walkIn;
        clearSelectedCustomer();
        customerSearch.value = '';
        resetCustomerSearch();
        clearErrors();
        setWalkIn(on);
        if (on && !sheet && state.selected.length) goToStep(2);
        announce(on ? 'Walk-in customer. No details needed.' : 'Walk-in customer turned off.');
    }));
    function clearCustomerMatch() {
        $('customer-id').value = '';
        state.customerMatches = [];
        $('customer-matches').hidden = true;
        $('customer-match-list').replaceChildren();
        $('booking-status-email').checked = false;
    }
    function showCustomerMatches(matches, count) {
        state.customerMatches = matches;
        const list = $('customer-match-list');
        list.replaceChildren();
        $('customer-match-message').textContent = count > matches.length
            ? 'Matching customers found. Choose a record, or refine the contact details.'
            : 'A matching customer already exists. Choose their record to continue.';
        matches.forEach(customer => {
            const button = element('button', 'rb-match');
            button.type = 'button';
            const info = element('span');
            info.append(element('strong', '', customer.name || 'Customer'));
            info.append(element('small', '', [customer.phone, customer.email].filter(Boolean).join(' · ')));
            const selected = element('span', '', 'Choose');
            button.append(info, selected);
            button.addEventListener('click', () => {
                setWalkIn(false);
                $('customer-id').value = String(customer.id);
                $('customer-name').value = customer.name || '';
                $('customer-phone').value = customer.phone || '';
                $('customer-email').value = customer.email || '';
                customerSearch.value = customer.name || '';
                $('booking-status-email').checked = false;
                updateReview();
                clearErrors();
                list.querySelectorAll('button').forEach(item => {
                    const active = item === button;
                    item.classList.toggle('is-selected', active);
                    item.setAttribute('aria-pressed', String(active));
                    item.lastElementChild.textContent = active ? 'Selected ✓' : 'Choose';
                });
                announce((customer.name || 'Customer') + ' selected. Review email choices before continuing.');
                $('booking-next').focus();
            });
            button.setAttribute('aria-pressed', 'false');
            list.append(button);
        });
        $('customer-matches').hidden = !matches.length;
    }
    const customerSearch = $('existing-customer-search');
    let customerTimer;
    let customerRequest;
    function resetCustomerSearch() {
        clearTimeout(customerTimer);
        customerRequest?.abort();
        $('customer-search-results').hidden = true;
        $('customer-search-results').replaceChildren();
        $('customer-search-status').hidden = true;
    }
    function customerSearchStatus(text) {
        $('customer-search-status').textContent = text;
        $('customer-search-status').hidden = false;
    }
    async function lookupCustomers(query) {
        const request = new AbortController();
        customerRequest = request;
        const url = new URL(@json(route('ra.fast_repair')), location.href);
        url.searchParams.set('customer_search', query);
        url.searchParams.set('branch_id', currentBranch()?.value || '');
        customerSearchStatus('Searching customers…');
        try {
            const response = await fetch(url, {headers:{Accept:'application/json'}, signal:request.signal});
            if (!response.ok) throw new Error('Customer search unavailable');
            const customers = await response.json();
            if (request.signal.aborted) return;
            const matches = $('customer-search-results');
            for (const customer of customers) {
                const option = element('button', 'rb-match');
                option.type = 'button';
                const details = element('span');
                details.append(element('strong', '', customer.name), element('small', '', [customer.phone, customer.email].filter(Boolean).join(' · ')));
                option.append(details, element('span', '', 'Select'));
                option.addEventListener('click', () => {
                    setWalkIn(false);
                    clearCustomerMatch();
                    $('customer-id').value = String(customer.id);
                    $('customer-name').value = customer.name || '';
                    $('customer-phone').value = customer.phone || '';
                    $('customer-email').value = customer.email || '';
                    customerSearch.value = customer.name || '';
                    resetCustomerSearch();
                    updateReview();
                    goToStep(2);
                    if (sheet) $('customer-phone').focus();
                });
                matches.append(option);
            }
            matches.hidden = !customers.length;
            $('customer-search-status').hidden = !!customers.length;
            if (!customers.length && sheet) {
                // A number typed where the name goes belongs in the mobile box.
                if (/^\+?\d[\d ]{8,}$/.test(query) && !$('customer-phone').value) {
                    $('customer-phone').value = query;
                    $('customer-name').value = '';
                    customerSearchStatus('New customer. Now add their name.');
                } else customerSearchStatus($('customer-phone').value ? 'New customer.' : 'New customer. Add their mobile number.');
            } else if (!customers.length) customerSearchStatus('No matching customer. Select Add new customer to continue.');
        } catch (error) {
            if (error.name !== 'AbortError') customerSearchStatus('Customer search is unavailable. Try again shortly.');
        }
    }
    if (sheet) $('customer-name').addEventListener('input', () => {
        resetCustomerSearch();
        const query = $('customer-name').value.trim();
        if (query.length >= 2) customerTimer = setTimeout(() => lookupCustomers(query), 250);
    });
    function clearSelectedCustomer() {
        clearCustomerMatch();
        for (const field of ['customer-name', 'customer-phone', 'customer-email']) $(field).value = '';
        updateReview();
    }
    customerSearch.addEventListener('input', () => {
        resetCustomerSearch();
        if ($('customer-id').value) clearSelectedCustomer();
        const query = customerSearch.value.trim();
        if (query.length >= 2) customerTimer = setTimeout(() => lookupCustomers(query), 250);
    });
    customerSearch.addEventListener('keydown', event => {
        if (event.key === 'Escape') resetCustomerSearch();
        if (event.key === 'ArrowDown') {
            const first = $('customer-search-results').querySelector('button');
            if (first) { event.preventDefault(); first.focus(); }
        }
    });
    $('new-booking-customer').addEventListener('click', () => {
        setWalkIn(false);
        clearSelectedCustomer();
        customerSearch.value = '';
        resetCustomerSearch();
        goToStep(2);
        $('customer-name').focus();
    });
    function bookingPayload() {
        return {
            counter_booking_key:form.elements.counter_booking_key.value,
            services:state.selected.map(item => ({service_id:item.id, repair_price:item.repair_price.trim()})),
            branch_id:currentBranch()?.value || '',
            customer_id:$('customer-id').value || null,
            ...(walkIn ? {walk_in:true} : {}),
            customer_name:$('customer-name').value.trim(),
            customer_phone:$('customer-phone').value.trim(),
            customer_email:$('customer-email').value.trim(),
            booking_email_receipt:$('booking-receipt').checked,
            repair_status_consent:$('booking-status-email').checked,
            marketing_opt_in:!!form.elements.marketing_opt_in?.checked,
            assigned_to:$('technician')?.value || null,
            fulfilment_mode:$('repair-mode').value,
            imei_serial:$('imei')?.value || '',
            notes:$('notes')?.value || '',
            ...($('due-date')?.value ? {due_date:$('due-date').value, due_time:$('due-time').value || null} : {}),
            ...(form.elements.found_by ? {found_by:form.elements.found_by.value || null, found_contact:form.elements.found_contact.value || null} : {})
        };
    }
    function setBusy(busy) {
        state.submitting = busy;
        if (busy) {
            cancelSearch();
            form.setAttribute('aria-busy', 'true');
            form.querySelectorAll('input:not([type="hidden"]),select,textarea,button').forEach(control => {
                disabledBeforeSubmit.set(control, control.disabled);
                control.disabled = true;
            });
            $('book-btn').textContent = 'Booking…';
        } else {
            form.removeAttribute('aria-busy');
            disabledBeforeSubmit.forEach((disabled, control) => { control.disabled = disabled; });
            disabledBeforeSubmit.clear();
            $('book-btn').textContent = sheet ? 'Book it in' : 'Confirm booking';
        }
        updateControls();
    }
    let imeiAsked = false;
    $('imei-nudge')?.querySelector('[data-imei-add]').addEventListener('click', () => {
        const more = $('imei').closest('details');
        if (more) more.open = true;
        $('imei').focus();
        $('imei').scrollIntoView({block:'center'});
    });
    async function submitBooking(event) {
        event.preventDefault();
        if (state.submitting || state.completed) return;
        if (state.step !== 3) { goToStep(Math.min(3, state.step + 1)); return; }
        for (let step = 1; step <= 3; step++) if (!validateStep(step)) return;
        const nudge = $('imei-nudge');
        if (nudge && !imeiAsked && !$('imei').value.trim()) {
            imeiAsked = true;
            nudge.hidden = false;
            nudge.style.display = 'flex';
            nudge.scrollIntoView({block:'nearest'});
            return;
        }
        if (nudge) { nudge.hidden = true; nudge.style.display = 'none'; }
        const payload = bookingPayload();
        clearErrors();
        setBusy(true);
        try {
            const response = await fetch(form.action, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json', Accept:'application/json', 'X-CSRF-TOKEN':csrf}, body:JSON.stringify(payload)});
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                setBusy(false);
                if (Array.isArray(data.customer_matches)) showCustomerMatches(data.customer_matches, Number(data.customer_match_count || data.customer_matches.length));
                const message = response.status === 419 ? 'Your session has expired. Refresh this page before booking.' : (data.message || 'The booking could not be saved. Please try again.');
                showErrors(data.errors || {}, message);
                if (data.customer_matches?.length) $('customer-match-list').querySelector('button')?.focus();
                return;
            }
            state.completed = true;
            if (sheet?.after && data.repair_id) {
                announce('Repair booked.');
                window.location.assign(sheet.after + '?booked=' + data.repair_id);
                return;
            }
            if (!data.redirect_url) {
                showErrors({}, 'The server received this booking but did not return its ticket link. Please check All tickets.');
                return;
            }
            const destination = new URL(data.redirect_url, window.location.href);
            if (destination.origin !== window.location.origin) {
                showErrors({}, 'The booking was saved. Please open All tickets to review it.');
                return;
            }
            announce('Repair booked. Opening your ticket.');
            window.location.assign(destination.href);
        } catch (error) {
            setBusy(false);
            showErrors({}, 'The connection was interrupted. Please check your connection and try again. Your booking details are still here.');
        } finally {
            if (!state.completed) setBusy(false);
        }
    }
    function fillOptions(select, entries, placeholder, label) {
        select.replaceChildren();
        const empty = element('option', '', placeholder);
        empty.value = '';
        select.append(empty);
        entries.forEach(item => {
            const option = element('option', '', label ? label(item) : item.name);
            option.value = String(item.id);
            select.append(option);
        });
    }
    function fillBrands() {
        fillOptions($('add-brand'), deviceBrands.filter(item => String(item.device_type_id) === $('add-type').value), 'Choose brand');
        fillModels();
    }
    function fillModels() {
        fillOptions($('add-model'), deviceModels.filter(item => String(item.device_brand_id) === $('add-brand').value), 'Choose model', item => item.model || item.name);
    }
    function prepareAdd() {
        if (state.submitting) return;
        $('add-error').hidden = true;
        $('add-error').textContent = '';
        fillOptions($('add-type'), deviceTypes, 'Choose type');
        fillOptions($('add-repair-type'), repairTypes, 'Choose repair');
        const chosen = state.selected[0];
        const hint = chosen ? {id:chosen.device_id, name:chosen.device_model, brand:chosen.device_brand} : state.matchedModel || (prefill?.model ? {id:prefill.model} : null);
        const match = hint ? deviceModels.find(item => hint.id ? Number(item.id) === Number(hint.id) : String(item.model).toLowerCase() === String(hint.name).toLowerCase() && String(item.brand).toLowerCase() === String(hint.brand).toLowerCase()) : null;
        if (match) {
            $('add-type').value = String(match.device_type_id);
            fillBrands();
            $('add-brand').value = String(match.device_brand_id);
            fillModels();
            $('add-model').value = String(match.id);
        } else fillBrands();
        const typeKnown = match && prefill?.repair && Number(match.id) === Number(prefill.model);
        if (typeKnown) $('add-repair-type').value = String(prefill.repair);
        $('add-price').value = '';
        $('add-repair-dialog').showModal();
        (typeKnown ? $('add-price') : match ? $('add-repair-type') : $('add-type')).focus();
    }
    function closeAdd() {
        if (state.savingRepair) return;
        $('add-repair-dialog').close();
        $('open-add')?.focus();
    }
    async function saveRepair() {
        if (state.savingRepair) return;
        const device = deviceModels.find(item => String(item.id) === $('add-model').value);
        const price = $('add-price').value.trim();
        const error = $('add-error');
        error.hidden = true;
        const reject = text => { error.textContent = text; error.hidden = false; };
        if (!device || !$('add-repair-type').value) { reject('Choose a device type, brand, model and repair type.'); return; }
        if (pricePence(price) === null) { reject('Enter a valid service price, for example 45.00.'); $('add-price').focus(); return; }
        if (state.selected.length >= 20) { reject('This booking already has 20 repairs. Remove one before adding another.'); return; }
        if (state.selected.length && identity(state.selected[0]) !== 'model:' + Number(device.id)) {
            reject('Choose ' + deviceTitle(state.selected[0]) + ' to add a repair to this booking.');
            return;
        }
        state.savingRepair = true;
        ['save-add', 'cancel-add', 'close-add'].forEach(id => { $(id).disabled = true; });
        $('save-add').textContent = 'Saving…';
        try {
            const response = await fetch(saveUrl, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json', Accept:'application/json', 'X-CSRF-TOKEN':csrf}, body:JSON.stringify({device_id:device.id, repair_type_id:$('add-repair-type').value, price})});
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Could not add this repair.');
            const service = data.service || data;
            if (state.selected.some(item => item.id === Number(service.id))) {
                $('add-repair-dialog').close();
                setChoiceError('This repair is already in your booking. Edit its booking price in Confirm.');
                search.focus();
            } else if (addService(service)) {
                $('add-repair-dialog').close();
                search.focus();
            } else reject('The repair was saved. Search for it to add it to the matching device booking.');
        } catch (error) {
            reject(error.message || 'Could not add this repair. Please try again.');
        } finally {
            state.savingRepair = false;
            ['save-add', 'cancel-add', 'close-add'].forEach(id => { $(id).disabled = false; });
            $('save-add').textContent = 'Save & add repair';
        }
    }
    search.addEventListener('input', () => queueSearch());
    search.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown') {
            const first = $('repair-results').querySelector('button:not(:disabled)');
            if (first) { event.preventDefault(); first.focus(); }
        }
        if (event.key === 'Enter') { event.preventDefault(); queueSearch(true); }
        if (event.key === 'Escape' && search.value) { event.preventDefault(); clearSearch(); }
    });
    $('clear-search').addEventListener('click', () => { clearSearch(); setChoiceError(''); });
    form.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.tagName === 'INPUT') event.preventDefault();
    });
    form.addEventListener('submit', submitBooking);
    form.addEventListener('mk-answer', updateControls);
    $('booking-next').addEventListener('click', () => goToStep(Math.min(3, state.step + 1)));
    $('booking-back').addEventListener('click', () => goToStep(Math.max(1, state.step - 1)));
    form.querySelectorAll('[data-step-to]').forEach(button => button.addEventListener('click', () => goToStep(Number(button.dataset.stepTo))));
    form.querySelectorAll('input[name="branch_id"]').forEach(input => input.addEventListener('change', () => {
        renderModes();
        renderTechnicians();
        updateReview();
        clearErrors();
        announce(input.dataset.branchName + ' selected. Repair methods updated.');
    }));
    $('repair-mode').addEventListener('change', () => { renderTotals(); clearErrors(); });
    ['customer-name', 'customer-phone', 'customer-email'].forEach(id => $(id).addEventListener('input', () => {
        if (walkIn && $('customer-name').value.trim()) setWalkIn(false);
        clearCustomerMatch();
        customerSearch.value = '';
        $(id).removeAttribute('aria-invalid');
        updateReview();
    }));
    function setSummaryOpen(open) {
        $('booking-summary').classList.toggle('is-open', open);
        $('summary-toggle').setAttribute('aria-expanded', String(open));
        $('summary-action').textContent = open ? 'Close' : 'View';
    }
    $('summary-toggle').addEventListener('click', () => {
        setSummaryOpen(!$('booking-summary').classList.contains('is-open'));
    });
    $('open-add')?.addEventListener('click', prepareAdd);
    $('cancel-add').addEventListener('click', closeAdd);
    $('close-add').addEventListener('click', closeAdd);
    $('add-type').addEventListener('change', fillBrands);
    $('add-brand').addEventListener('change', fillModels);
    $('save-add').addEventListener('click', saveRepair);
    $('add-repair-dialog').addEventListener('cancel', event => { if (state.savingRepair) event.preventDefault(); });
    state.selected = (Array.isArray(restoredServices) ? restoredServices : Object.values(restoredServices || {})).map(normalizeService).filter(item => item.id);
    renderModes(initialMode);
    renderTechnicians(initialTechnician);
    renderSelected();
    updateReview();
    showSearchPrompt();
    setStep(1, false);
    const find = @json($find ?? '');
    if (prefill?.walkIn) { setWalkIn(true); if (!sheet && state.selected.length && !find) goToStep(2); }
    if (find && !Object.keys(initialErrors || {}).length) { search.value = find; queueSearch(true); }
    // Asked for in the chat, but this shop has no price for it yet: the box to add it opens with the model and repair chosen.
    if (prefill?.model && document.getElementById('open-add') && !Object.keys(initialErrors || {}).length && deviceModels.some(item => Number(item.id) === Number(prefill.model))) prepareAdd();
    if (Object.keys(initialErrors || {}).length) showErrors(initialErrors);
})();
</script>
