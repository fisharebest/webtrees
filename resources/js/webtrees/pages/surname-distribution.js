'use strict';

import { requireDatasetValue, requireElement } from '../dom';
import { buildLeafletJsMap } from '../map';
import { parseJsonDataset } from '../map-sidebar';

export function initializeSurnameDistribution(root) {
  root.querySelectorAll('[data-wt-surname-periods]').forEach((container) => {
    const periods = parseJsonDataset(requireDatasetValue(container, 'wtSurnamePeriods', 'surname periods'), 'surname periods');
    const config = parseJsonDataset(requireDatasetValue(container, 'wtLeafletConfig', 'surname map config'), 'surname map config');
    const slider = requireElement(container, 'input[type="range"]', HTMLInputElement, 'surname year');
    const year = requireElement(container, 'output', HTMLOutputElement, 'selected year');
    const button = container.querySelector('[data-wt-play]');
    const numbers = new Intl.NumberFormat(document.documentElement.lang, { useGrouping: false });
    const bounds = L.latLngBounds(periods.map(([, , latitude, longitude]) => [latitude, longitude]));
    const reset = () => map.fitBounds(bounds, { padding: [40, 40], maxZoom: 12 });
    const map = buildLeafletJsMap('wt-surname-distribution', config, reset);
    reset();

    const canvas = L.DomUtil.create('canvas', 'leaflet-zoom-hide pe-none', map.getPane('overlayPane'));
    const context = canvas.getContext('2d');
    const radius = 36;
    const cloud = document.createElement('canvas');
    cloud.width = cloud.height = 2 * radius;
    const brush = cloud.getContext('2d');
    const gradient = brush.createRadialGradient(radius, radius, 0, radius, radius, radius);
    gradient.addColorStop(0, 'rgba(44, 28, 160, 0.35)');
    gradient.addColorStop(1, 'rgba(44, 28, 160, 0)');
    brush.fillStyle = gradient;
    brush.fillRect(0, 0, cloud.width, cloud.height);

    function draw() {
      const selected = slider.valueAsNumber;
      const size = map.getSize();
      canvas.width = size.x;
      canvas.height = size.y;
      L.DomUtil.setPosition(canvas, map.containerPointToLayerPoint([0, 0]));

      // A fixed opacity scale makes the same population comparable across years.
      for (const [first, last, latitude, longitude] of periods) {
        if (first <= selected && selected <= last) {
          const point = map.latLngToContainerPoint([latitude, longitude]);
          context.drawImage(cloud, point.x - radius, point.y - radius);
        }
      }

      year.value = numbers.format(selected);
    }

    map.on('moveend resize', draw);
    document.getElementById('surname-population-tab')?.addEventListener('shown.bs.tab', () => {
      map.invalidateSize();
      draw();
    });
    slider.addEventListener('input', draw);
    draw();

    if (button) {
      const yearsPerSecond = 10;
      let timer = null;
      const stop = () => {
        window.clearInterval(timer);
        timer = null;
        button.firstElementChild.hidden = false;
        button.lastElementChild.hidden = true;
      };

      button.addEventListener('click', () => {
        if (timer !== null) {
          stop();
          return;
        }

        if (slider.value === slider.max) {
          slider.value = slider.min;
          draw();
        }
        button.firstElementChild.hidden = true;
        button.lastElementChild.hidden = false;
        timer = window.setInterval(() => {
          slider.stepUp();
          draw();
          if (slider.value === slider.max) {
            stop();
          }
        }, 1000 / yearsPerSecond);
      });
      slider.addEventListener('input', stop);
      document.getElementById('surname-population-tab')?.addEventListener('hide.bs.tab', stop);
      window.addEventListener('pagehide', stop);
    }
  });
}
