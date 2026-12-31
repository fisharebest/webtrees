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

/**
 * Convert decimal degrees, degrees/minutes or degrees/minutes/seconds to GEDCOM.
 *
 * @param {string} value
 * @param {string} positivePrefix
 * @param {string} negativePrefix
 * @param {number} limit
 * @returns {string|null}
 */
function parseLatLong(value, positivePrefix, negativePrefix, limit) {
  const text = value.trim().toUpperCase()
    .replace(/,/g, '.')
    .replace(/\u2212/g, '-')
    .replace(/DEG(?:REES?)?/g, '°')
    .replace(/′/g, "'")
    .replace(/″/g, '"')
    .replace(/\s+/g, ' ')
    .replace(/ *([°:'"]) */g, '$1');

  if (text === '') {
    return '';
  }

  // Accept one sign or hemisphere, never competing directions.
  const [, prefix, coordinate, suffix] = text.match(/^([NSEW+-])? ?(.*?) ?([NSEW])?$/);
  if (prefix && suffix) {
    return null;
  }

  let hemisphere = prefix || suffix || positivePrefix;
  if (hemisphere === '+') {
    hemisphere = positivePrefix;
  } else if (hemisphere === '-') {
    hemisphere = negativePrefix;
  } else if (hemisphere !== positivePrefix && hemisphere !== negativePrefix) {
    return null;
  }

  const decimal = coordinate.match(/^(\d+(?:\.\d+)?|\.\d+)°?$/);
  if (decimal) {
    const degrees = decimal[1].replace(/^\./, '0.');
    return Number(degrees) <= limit ? hemisphere + degrees : null;
  }

  // Only the smallest unit may have a fractional part.
  const parts = coordinate.match(/^(\d+)[°: ](\d+)[': ](\d+(?:\.\d+)?)"?$/) ||
    coordinate.match(/^(\d+)[°: ](\d+(?:\.\d+)?)'?$/);
  if (!parts) {
    return null;
  }

  const [, degrees, minutes, seconds = 0] = parts.map(Number);
  const total = degrees + minutes / 60 + seconds / 3600;
  if (minutes >= 60 || seconds >= 60 || total > limit) {
    return null;
  }

  return hemisphere + Number(total.toFixed(6));
}

export function decimalCoordinate(field) {
  const coordinate = field.hasAttribute('data-wt-reformat-latitude')
    ? parseLatLong(field.value, 'N', 'S', 90)
    : parseLatLong(field.value, 'E', 'W', 180);

  if (!coordinate) {
    return '';
  }

  return coordinate.replace(/^[NE]/, '').replace(/^[SW]/, '-');
}

function reformatLatLong(field, positivePrefix, negativePrefix, limit) {
  const coordinate = parseLatLong(field.value, positivePrefix, negativePrefix, limit);
  if (coordinate === null) {
    field.setCustomValidity(field.dataset.wtCoordinateError);
    return;
  }

  field.setCustomValidity('');
  field.value = coordinate;
}

/**
 * @param {HTMLInputElement} field
 */
export function reformatLatitude(field) {
  reformatLatLong(field, 'N', 'S', 90);
}

/**
 * @param {HTMLInputElement} field
 */
export function reformatLongitude(field) {
  reformatLatLong(field, 'E', 'W', 180);
}

/**
 * Initialize latitude/longitude inputs that should be normalized on change.
 *
 * @param {ParentNode} root
 */
export function initializeLatLongReformatInputs(root) {
  root.querySelectorAll('input[data-wt-reformat-latitude]').forEach((element) => {
    if (!(element instanceof HTMLInputElement)) {
      throw new Error('Latitude reformat control must be an input element.');
    }

    element.addEventListener('change', () => {
      reformatLatitude(element);
    });
  });

  root.querySelectorAll('input[data-wt-reformat-longitude]').forEach((element) => {
    if (!(element instanceof HTMLInputElement)) {
      throw new Error('Longitude reformat control must be an input element.');
    }

    element.addEventListener('change', () => {
      reformatLongitude(element);
    });
  });
}
