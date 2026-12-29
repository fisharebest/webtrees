'use strict';

import { requireElement } from '../dom';

export function initializeSurnameIndex(root) {
  const element = root.querySelector('#wt-surname-index');
  if (!element) {
    return;
  }

  const toggle = requireElement(root, 'input[aria-controls="wt-surname-index"][data-wt-married]', HTMLInputElement, 'surname index married names');
  const dataTable = new DataTable(element);
  // Special entries have no searchable surname, even when their counts match the query.
  dataTable.column(0).search.fixed('surname', name => name !== '' || !dataTable.search()).draw(false);

  toggle.addEventListener('change', async () => {
    const url = new URL(window.location.href);
    if (toggle.checked) {
      url.searchParams.set('married', '1');
    } else {
      url.searchParams.delete('married');
    }

    const fragment = new URL(url);
    fragment.searchParams.set('fragment', '1');
    toggle.disabled = true;
    try {
      const response = await fetch(fragment);
      if (!response.ok) {
        throw new Error(response.statusText);
      }
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      const rows = doc.querySelector('#wt-surname-index tbody').rows;
      dataTable.clear().rows.add(Array.from(rows)).draw();
      history.replaceState(history.state, '', url);
    } catch {
      window.location.assign(url);
    } finally {
      toggle.disabled = false;
    }
  });
}
