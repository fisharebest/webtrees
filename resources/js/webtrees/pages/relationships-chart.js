import { requireDatasetValue } from '../dom';

/** @param {ParentNode} root */
export function initializeRelationshipsChart(root) {
  root.querySelectorAll('button[data-wt-more-relationships]').forEach((button) => {
    button.addEventListener('click', async () => {
      const url = requireDatasetValue(button, 'wtMoreRelationships', 'next relationships URL');
      const results = document.createElement('div');
      button.before(results);
      button.disabled = true;

      try {
        const response = await window.webtrees.load(results, url);
        if (response.ok) {
          button.replaceWith(...results.childNodes);
          results.remove();
        }
      } catch (error) {
        results.remove();
        console.error('Failed to load more relationships', { url, error });
      } finally {
        button.disabled = false;
      }
    });
  });
}
