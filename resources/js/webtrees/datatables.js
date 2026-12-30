/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

import {initializeWhenReady} from './dom';

/**
 * Initialize column filter checkboxes for a table.
 *
 * @param {HTMLElement} toolbar
 * @param {DataTable} dataTable
 */
function initializeFilterButtons(toolbar, dataTable) {
    // Reveal the toolbar now that the table is ready
    toolbar.classList.remove('d-none');

    toolbar.addEventListener('click', function (event) {
        const checkbox = event.target.closest('input[data-filter-column]');

        if (checkbox === null) {
            return;
        }

        // Deselect other options in the same group
        const group = checkbox.closest('.btn-group');
        if (group) {
            group.querySelectorAll('input[type="checkbox"]').forEach(function (sibling) {
                if (sibling !== checkbox) {
                    sibling.checked = false;
                }
            });
        }

        // Apply (or clear) this filter
        const filter = checkbox.checked ? checkbox.dataset.filterValue : '';
        const column = dataTable.column(parseInt(checkbox.dataset.filterColumn, 10));
        column.search(filter).draw();
    });
}

function initializeListFilters(toolbar, dataTable) {
    const year = toolbar.querySelector('[data-wt-alive-year]');
    const task = toolbar.querySelector('[data-wt-research-task]');
    const married = toolbar.querySelector('[data-wt-married]');

    year?.addEventListener('input', () => {
        const value = year.value.trim();
        const selected = /^-?\d+$/.test(value) ? Number(value) : NaN;
        dataTable.search.fixed('alive-year', value === '' ? null : (text, data, index) => {
            const {wtBirthYear, wtDeathYear} = dataTable.row(index).node().dataset;
            return Number(wtBirthYear) <= selected && selected <= Number(wtDeathYear);
        }).draw();
    });

    task?.addEventListener('change', () => {
        const selected = task.value;
        dataTable.search.fixed('research-task', selected === '' ? null : (text, data, index) => {
            return dataTable.row(index).node().dataset.wtTasks.split(' ').includes(selected);
        }).draw();
    });

    if (married) {
        const rows = dataTable.rows({order: 'index'}).nodes().toArray();
        const regular = rows.filter(row => !row.hasAttribute('data-wt-married-only'));
        const numbers = new Intl.NumberFormat(document.documentElement.lang);
        const update = () => {
            const visible = married.checked ? rows : regular;
            const counts = new Map();
            for (const row of visible) {
                for (const key of row.dataset.wtTasks.split(' ')) {
                    counts.set(key, (counts.get(key) ?? 0) + 1);
                }
            }
            for (const option of task.querySelectorAll('option[data-label]')) {
                const count = counts.get(option.value) ?? 0;
                option.textContent = `${option.dataset.label} (${numbers.format(count)})`;
                option.disabled = count === 0;
            }
            dataTable.clear().rows.add(visible).draw();
        };
        married.addEventListener('change', update);
        update();
    }
}

/**
 * Initialize the "show parents" toggle button within a table.
 *
 * @param {HTMLTableElement} element
 */
function initializeParentToggle(element) {
    element.addEventListener('click', function (event) {
        const toggle = event.target.closest('#btn-toggle-parents');

        if (toggle === null) {
            return;
        }

        element.querySelectorAll('.wt-individual-list-parents').forEach(function (parent) {
            if (parent.style.display === 'none') {
                parent.style.removeProperty('display');
            } else {
                parent.style.display = 'none';
            }
        });
    });
}

function initializeTablePreview(element, button) {
    const extraRows = Array.from(element.tBodies[0].rows).slice(10);
    extraRows.forEach(row => row.hidden = true);
    element.classList.remove('d-none');

    let table;
    button.addEventListener('click', () => {
        const expand = button.getAttribute('aria-expanded') === 'false';
        if (expand) {
            extraRows.forEach(row => row.hidden = false);
            table = new DataTable(element);
        } else {
            // Destroying the DataTable restores the original frequency order.
            table.destroy();
            extraRows.forEach(row => row.hidden = true);
        }
        button.setAttribute('aria-expanded', String(expand));
        button.firstElementChild.hidden = expand;
        button.lastElementChild.hidden = !expand;
    });
}

function initializeTables() {
    document.querySelectorAll('table.wt-datatables.d-none').forEach(function (element) {
        const preview = element.nextElementSibling;
        if (preview?.hasAttribute('data-wt-table-preview')) {
            initializeTablePreview(element, preview);
            return;
        }

        // Capture the toolbar before DataTables wraps the table in a container div.
        const toolbar = element.previousElementSibling;

        const dataTable = new DataTable(element);

        if (element.id === 'wt-messages') {
            // The message linked from the dashboard arrives after the initial page load.
            dataTable.one('draw', () => element.querySelector('details[open]')?.scrollIntoView());
        }

        if (element.classList.contains('wt-table-individual') || element.classList.contains('wt-table-family')) {
            if (toolbar !== null && toolbar.classList.contains('wt-table-filters')) {
                initializeFilterButtons(toolbar, dataTable);
                initializeListFilters(toolbar, dataTable);
            }

            initializeParentToggle(element);
        }

        // DataTables start hidden to prevent FOUC.
        element.classList.remove('d-none');
    });
}

/**
 * Configure DataTables and initialize matching tables on initial load and DOM updates.
 */
export function initializeDatatables() {
    // The usual bootstrap table-responsive wrapper doesn't work with datatables, as it also scrolls any
    // pagination/filter/etc. controls.
    DataTable.ext.classes.layout.tableCell += ' table-responsive';
    DataTable.ext.oSort['text-asc'] = (x, y) => x.localeCompare(y, document.documentElement.lang, {sensitivity: 'base'});
    DataTable.ext.oSort['text-desc'] = (x, y) => y.localeCompare(x, document.documentElement.lang, {sensitivity: 'base'});

    initializeWhenReady(() => initializeTables());
}
