const EMOJI_PATTERN = /[\p{Extended_Pictographic}\p{Regional_Indicator}\uFE0F\u20E3]/u;

function isEditableInput(target) {
    return target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement;
}

function rejectInput(event) {
    event.preventDefault();
}

function numericRules(target) {
    if (target.dataset.numericOnly === 'true') {
        return {
            allowDecimal: false,
            allowNegative: target.dataset.numericSigned === 'true',
        };
    }

    if (target.type === 'number') {
        const step = target.getAttribute('step');
        const min = target.getAttribute('min');
        return {
            allowDecimal: step === 'any' || (step !== null && Number(step) % 1 !== 0),
            allowNegative: min === null || Number(min) < 0,
        };
    }

    if (target.inputMode === 'decimal') {
        return { allowDecimal: true, allowNegative: false };
    }

    return null;
}

function matchesNumericFormat(value, { allowDecimal, allowNegative }) {
    const sign = allowNegative ? '-?' : '';
    const digits = allowDecimal ? '\\d*(?:\\.\\d*)?' : '\\d*';
    return new RegExp(`^${sign}${digits}$`).test(value);
}

function proposedValue(target, insertedText) {
    const value = target.value ?? '';
    if (target.type === 'number' && target.selectionStart === null) {
        return `${value}${insertedText}`;
    }

    const start = target.selectionStart ?? value.length;
    const end = target.selectionEnd ?? start;
    return `${value.slice(0, start)}${insertedText}${value.slice(end)}`;
}

function validateInsertion(event) {
    const target = event.target;
    if (!isEditableInput(target) || target.disabled || target.readOnly || typeof event.data !== 'string') {
        return;
    }

    if (EMOJI_PATTERN.test(event.data)) {
        rejectInput(event);
        return;
    }

    const rules = numericRules(target);
    if (rules && !matchesNumericFormat(proposedValue(target, event.data), rules)) {
        rejectInput(event);
    }
}

function validatePaste(event) {
    const target = event.target;
    if (!isEditableInput(target) || target.disabled || target.readOnly) {
        return;
    }

    const pastedText = event.clipboardData?.getData('text/plain') ?? '';
    if (!pastedText) {
        return;
    }

    if (EMOJI_PATTERN.test(pastedText)) {
        rejectInput(event);
        return;
    }

    const rules = numericRules(target);
    if (rules && !matchesNumericFormat(proposedValue(target, pastedText), rules)) {
        rejectInput(event);
    }
}

function validateDrop(event) {
    const target = event.target;
    if (!isEditableInput(target) || target.disabled || target.readOnly) {
        return;
    }

    const droppedText = event.dataTransfer?.getData('text/plain') ?? '';
    if (!droppedText) {
        return;
    }

    if (EMOJI_PATTERN.test(droppedText)) {
        rejectInput(event);
        return;
    }

    const rules = numericRules(target);
    if (rules && !matchesNumericFormat(proposedValue(target, droppedText), rules)) {
        rejectInput(event);
    }
}

export function installInputValidation() {
    document.addEventListener('beforeinput', validateInsertion, true);
    document.addEventListener('paste', validatePaste, true);
    document.addEventListener('drop', validateDrop, true);

    return () => {
        document.removeEventListener('beforeinput', validateInsertion, true);
        document.removeEventListener('paste', validatePaste, true);
        document.removeEventListener('drop', validateDrop, true);
    };
}
