// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Reads and shows the form fields of one question.
 *
 * @module     mod_twostage/fields
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Fields of one question as they would be sent.
 *
 * @param {HTMLFormElement} form
 * @param {string} prefix Beginning of the names.
 * @returns {object} Values by name.
 */
export const collect = (form, prefix) => {
    const fields = {};
    for (const [name, value] of new FormData(form)) {
        if (name.startsWith(prefix) && typeof value === 'string') {
            // Of several fields with one name the last one counts, as on the server.
            fields[name] = value;
        }
    }
    return fields;
};

/**
 * Text for comparing. The technical counter of the question engine does not belong to the answer.
 *
 * @param {object} fields
 * @returns {string}
 */
export const fingerprint = (fields) => JSON.stringify(
    Object.keys(fields).filter((name) => !name.endsWith(':sequencecheck')).sort().map((name) => [name, fields[name]])
);

/**
 * Value of the technical counter, which grows when there is new feedback.
 *
 * @param {object} fields
 * @returns {string|undefined}
 */
export const counter = (fields) => fields[Object.keys(fields).find((name) => name.endsWith(':sequencecheck'))];

/**
 * Shows the values in the inputs of a question.
 *
 * @param {HTMLElement} question
 * @param {object} fields
 */
export const show = (question, fields) => {
    question.querySelectorAll('input[name], select[name], textarea[name]').forEach((input) => {
        if (input.name.endsWith(':sequencecheck') || input.type === 'submit') {
            return;
        }
        const value = fields[input.name];
        if (input.type === 'radio') {
            input.checked = value !== undefined && input.value === value;
        } else if (input.type === 'checkbox') {
            input.checked = value !== undefined && value === input.value;
        } else if (input.type !== 'hidden' && value !== undefined) {
            input.value = value;
        }
    });
};

/**
 * Describes an answer in words, for comparing two versions.
 *
 * @param {HTMLElement} question
 * @param {object} fields
 * @returns {string}
 */
export const describe = (question, fields) => {
    const parts = [];
    question.querySelectorAll('input[name], select[name], textarea[name]').forEach((input) => {
        const value = fields[input.name];
        if (value === undefined || value === '' || input.name.endsWith(':sequencecheck')) {
            return;
        }
        if (input.type === 'radio' || input.type === 'checkbox') {
            if (input.value === value && !input.closest('.visually-hidden')) {
                const label = input.getAttribute('aria-labelledby');
                parts.push((label && document.getElementById(label) || input.parentElement).textContent.trim());
            }
        } else if (input.tagName === 'SELECT') {
            parts.push([...input.options].find((option) => option.value === value)?.textContent.trim() ?? value);
        } else if (input.type !== 'hidden') {
            const box = document.createElement('div');
            box.textContent = value;
            // Texts of an editor are HTML. Parsed in an own document, nothing in them is loaded or run.
            parts.push(input.tagName === 'TEXTAREA' && value.startsWith('<')
                ? new DOMParser().parseFromString(value, 'text/html').body.textContent.trim()
                : box.textContent);
        }
    });
    return parts.join('; ');
};
