'use strict';

import { requireDatasetValue, requireElement } from '../dom';
import { decimalCoordinate } from '../forms/lat-long';
import { httpPost } from '../http';
import { buildLeafletJsMap } from '../map';
import { parseJsonDataset } from '../map-sidebar';

function restorePosition(position) {
  history.replaceState({ ...history.state, coordinateEditor: null }, '');
  const tab = document.getElementById(position.tab);
  if (tab) {
    bootstrap.Tab.getOrCreateInstance(tab).show();
  }
  requestAnimationFrame(() => {
    const sidebar = document.querySelector('.wt-map-sidebar[data-wt-map-sidebar]');
    if (sidebar) {
      sidebar.scrollTop = position.sidebar;
    }
    window.scrollTo({ top: position.scroll, behavior: 'instant' });
  });
}

export function initializeLocationEditor(root) {
  if (root === document.body && history.state?.coordinateEditor) {
    restorePosition(history.state.coordinateEditor);
  }

  const page = root.querySelector('[data-wt-location-editor]');
  if (!(page instanceof HTMLElement)) {
    return;
  }

  // The AJAX response can arrive while Bootstrap is still showing the backdrop.
  const modal = page.closest('.modal');
  if (modal && !modal.classList.contains('show')) {
    modal.addEventListener('shown.bs.modal', () => initializeLocationEditor(root), { once: true });
    return;
  }

  const leafletConfig = parseJsonDataset(requireDatasetValue(page, 'wtLeafletConfig', 'leaflet config'), 'leaflet config');
  let markerPosition = parseJsonDataset(requireDatasetValue(page, 'wtMarkerPosition', 'marker position'), 'marker position');
  let mapBounds = parseJsonDataset(requireDatasetValue(page, 'wtMapBounds', 'map bounds'), 'map bounds');
  const searchLabel = requireDatasetValue(page, 'wtSearchLabel', 'search label');
  const nothingFound = requireDatasetValue(page, 'wtNothingFound', 'nothing found message');
  let locationName = page.dataset.wtLocationName;
  const iconImagePath = requireDatasetValue(page, 'wtIconImagePath', 'leaflet icon image path');
  const addPlace = requireDatasetValue(page, 'wtAddPlace', 'add place mode') === '1';

  const form = requireElement(page, 'form', HTMLFormElement, 'location editor form');
  const latitudeField = requireElement(page, '#new_place_lati', HTMLInputElement, 'latitude field');
  const longitudeField = requireElement(page, '#new_place_long', HTMLInputElement, 'longitude field');
  const placeNameField = page.querySelector('#new_place_name');

  if (form.method === 'dialog') {
    const trigger = document.getElementById(page.closest('.modal-content').dataset.wtTriggerId);
    const latitude = document.getElementById(trigger.dataset.wtLatitudeId);
    const longitude = document.getElementById(trigger.dataset.wtLongitudeId);
    locationName = trigger.dataset.wtPlaceId ? document.getElementById(trigger.dataset.wtPlaceId).value : '';
    latitudeField.defaultValue = decimalCoordinate(latitude);
    longitudeField.defaultValue = decimalCoordinate(longitude);

    if (latitudeField.value && longitudeField.value) {
      markerPosition = [latitudeField.valueAsNumber, longitudeField.valueAsNumber];
      mapBounds = L.latLng(markerPosition).toBounds(2000);
    }

    form.addEventListener('submit', (event) => {
      event.preventDefault();
      latitude.value = latitudeField.value;
      longitude.value = longitudeField.value;
      latitude.dispatchEvent(new Event('change', { bubbles: true }));
      longitude.dispatchEvent(new Event('change', { bubbles: true }));
      bootstrap.Modal.getInstance(modal).hide();
    });
  }

  // postcss_image_inliner breaks Leaflet autodetection of image paths.
  L.Icon.Default.imagePath = iconImagePath;

  const marker = L.marker(markerPosition, {
    draggable: true,
  });

  const resetCallback = (event) => {
    event.preventDefault();
    map.fitBounds(mapBounds, { padding: [50, 30] });
    marker.setLatLng(markerPosition);
    form.reset();
  };

  const geocoder = new L.Control.geocoder({
    position: 'bottomleft',
    defaultMarkGeocode: false,
    expand: 'click',
    showResultIcons: true,
    query: locationName,
    placeholder: placeNameField?.labels?.[0]?.textContent?.trim() ?? searchLabel,
    errorMessage: nothingFound,
    iconLabel: searchLabel,
    inputLabel: searchLabel,
  });

  const map = buildLeafletJsMap('wt-location-editor-map', leafletConfig, resetCallback)
    .addControl(geocoder)
    .addLayer(marker)
    .fitBounds(mapBounds, { padding: [50, 30] });

  if (modal) {
    modal.addEventListener('hidden.bs.modal', () => map.remove(), { once: true });
  }

  if (modal && form.method === 'post') {
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const save = form.querySelector('[type="submit"]');
      save.disabled = true;
      try {
        const response = await httpPost(form.action, new FormData(form));
        if (!response.ok || !(await response.json()).saved) {
          throw new Error(form.dataset.wtSaveError);
        }

        const coordinateEditor = {
          scroll: window.scrollY,
          sidebar: document.querySelector('.wt-map-sidebar[data-wt-map-sidebar]')?.scrollTop,
          tab: modal.dataset.wtReturnTab,
        };
        history.replaceState({ ...history.state, coordinateEditor }, '');
        window.location.reload();
      } catch (error) {
        save.disabled = false;
        const message = form.querySelector('[role="alert"]');
        message.textContent = error.message;
        message.hidden = false;
      }
    });
  }

  marker.on('dragend', () => {
    const coords = marker.getLatLng().wrap();
    marker.setLatLng(coords);
    map.panTo(coords);
    latitudeField.value = Number(coords.lat).toFixed(5);
    longitudeField.value = Number(coords.lng).toFixed(5);
  });

  geocoder.on('markgeocode', (result) => {
    const coords = result.geocode.center;
    const place = result.geocode.name.split(',', 1).toString();

    marker.setLatLng(coords);
    map.panTo(coords);

    if (addPlace) {
      placeNameField.value = place;
    }

    latitudeField.value = Number(coords.lat).toFixed(5);
    longitudeField.value = Number(coords.lng).toFixed(5);
  });

  map.on('zoomend', () => {
    if (!map.getBounds().contains(marker.getLatLng())) {
      map.panTo(marker.getLatLng());
    }
  });

  page.querySelectorAll('.editable').forEach((element) => {
    element.addEventListener('change', () => {
      const lat = latitudeField.value;
      const lng = longitudeField.value;

      if (!lat || !lng || !latitudeField.validity.valid || !longitudeField.validity.valid) {
        return;
      }

      marker.setLatLng([lat, lng]);
      map.panTo([lat, lng]);
    });
  });

  const geocoderIcon = page.querySelector('.leaflet-control-geocoder-icon');

  if (geocoderIcon instanceof HTMLElement) {
    geocoderIcon.setAttribute('title', searchLabel);
  }
}
