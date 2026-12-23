'use strict';

import { requireDatasetValue, requireElement } from '../dom';

const unixEpochJulianDay = 2440588;
const millisecondsPerDay = 86400000;
const dateFromDay = (day) => new Date((day - unixEpochJulianDay) * millisecondsPerDay);
const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

// Clamp anniversaries to the last day of short months, including February.
function ageBetween(start, end) {
  const anniversary = (months) => {
    const date = new Date(start);
    date.setUTCMonth(start.getUTCMonth() + months + 1, 0);
    date.setUTCDate(Math.min(start.getUTCDate(), date.getUTCDate()));
    return date;
  };

  let months = (end.getUTCFullYear() - start.getUTCFullYear()) * 12 + end.getUTCMonth() - start.getUTCMonth();
  if (anniversary(months) > end) {
    months--;
  }

  const days = (end.getTime() - anniversary(months).getTime()) / millisecondsPerDay;
  return [Math.floor(months / 12), months % 12, days];
}

function timelineNumber(element, key) {
  const value = Number(requireDatasetValue(element, key, key));
  if (!Number.isFinite(value)) {
    throw new Error('Invalid timeline value: ' + key);
  }
  return value;
}

function createLine(points, cssClass) {
  const line = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
  line.setAttribute('points', points);
  line.setAttribute('class', cssClass);
  return line;
}

export function initializeTimelineChartPage(root) {
  root.querySelectorAll('[data-wt-timeline-chart]').forEach((chart) => {
    const overlay = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    overlay.setAttribute('class', 'wt-timeline-overlay');
    overlay.setAttribute('aria-hidden', 'true');
    chart.prepend(overlay);
    const axisOffset = timelineNumber(chart, 'wtTimelineAxisOffset');
    const labelOffset = timelineNumber(chart, 'wtTimelineLabelOffset');
    const pixelsPerDay = timelineNumber(chart, 'wtTimelinePixelsPerDay');
    const baseDay = timelineNumber(chart, 'wtTimelineBaseDay');
    const bottomY = timelineNumber(chart, 'wtTimelineBottomY');
    const yearAbbrev = requireDatasetValue(chart, 'wtTimelineYearAbbrev', 'timeline year abbreviation');
    const monthAbbrev = requireDatasetValue(chart, 'wtTimelineMonthAbbrev', 'timeline month abbreviation');
    const dayAbbrev = requireDatasetValue(chart, 'wtTimelineDayAbbrev', 'timeline day abbreviation');
    const isRtl = chart.dataset.wtTimelineDirection === 'rtl';
    const direction = isRtl ? -1 : 1;
    const dateFormatter = new Intl.DateTimeFormat(document.documentElement.lang || undefined, {
      dateStyle: 'medium',
      timeZone: 'UTC',
    });
    const facts = Array.from(chart.querySelectorAll('[data-wt-timeline-fact]'));
    const cursors = Array.from(chart.querySelectorAll('[data-wt-timeline-agebox]'));
    const eventY = (fact) => timelineNumber(fact, 'wtTimelineMeanY');
    const centerY = (box) => Number.parseFloat(box.style.top);

    // The axis end stays at the date even when a label is moved to avoid an overlap.
    const redrawOverlay = () => {
      const bounds = chart.getBoundingClientRect();
      const width = bounds.width;
      const axis = isRtl ? width - axisOffset : axisOffset;
      const lines = [createLine(`${axis},0 ${axis},${bottomY}`, 'wt-timeline-axis-line')];
      let above = 10;
      let below = 10;
      // Allow room for wrapped or displaced labels beyond the ends of the axis.
      const anchorX = (box) => {
        const rect = box.getBoundingClientRect();
        // Keep the origin fixed as the cursor moves away from the top.
        above = Math.max(above, rect.height / 2);
        below = Math.max(below, rect.bottom - bounds.bottom);
        return (isRtl ? rect.right : rect.left) - bounds.left;
      };
      overlay.setAttribute('width', String(width));
      overlay.setAttribute('height', String(bottomY));

      facts.forEach((fact) => {
        const x = anchorX(fact);
        const y = centerY(fact);
        const bend = x - direction * (labelOffset - axisOffset);
        lines.push(createLine(`${axis},${eventY(fact)} ${bend},${y} ${x},${y}`, 'wt-timeline-fact-line'));
      });

      cursors.forEach((cursor) => {
        if (cursor.offsetWidth > 0) {
          const y = centerY(cursor);
          lines.push(createLine(`${axis},${y} ${anchorX(cursor)},${y}`, 'wt-timeline-age-line'));
        }
      });

      chart.style.marginBlock = `${Math.ceil(above)}px ${Math.ceil(below)}px`;
      overlay.replaceChildren(...lines);
    };

    const updateCursor = (cursor, y) => {
      const birthDay = timelineNumber(cursor, 'wtTimelineBirthDay');
      const birthY = (birthDay - baseDay) * pixelsPerDay;
      // A single screen pixel can span several weeks. Snap to the exact birth date.
      if (Math.abs(y - birthY) <= 0.5) {
        y = birthY;
      }
      cursor.style.top = y + 'px';
      const day = baseDay + Math.round(y / pixelsPerDay);
      const date = dateFromDay(day);
      const birth = dateFromDay(birthDay);
      const sign = day < birthDay ? -1 : 1;
      const [years, months, days] = day < birthDay ? ageBetween(date, birth) : ageBetween(birth, date);
      const index = timelineNumber(cursor, 'wtTimelinePersonIndex');
      requireElement(cursor, '#yearform' + index, HTMLElement, 'cursor date').textContent = dateFormatter.format(date);
      requireElement(cursor, '#ageform' + index, HTMLElement, 'cursor age').textContent =
        `${sign * years}${yearAbbrev} ${sign * months}${monthAbbrev} ${sign * days}${dayAbbrev}`;
    };

    cursors.forEach((cursor) => updateCursor(cursor, centerY(cursor)));

    chart.addEventListener('pointerdown', (event) => {
      const box = event.target.closest('[data-wt-timeline-fact], [data-wt-timeline-agebox]');
      if (!box || !event.isPrimary || event.button !== 0 || event.target.closest('a')) {
        return;
      }

      const startY = centerY(box);
      const startX = Number.parseFloat(box.style.insetInlineStart);
      const move = (pointer) => {
        if (pointer.pointerId !== event.pointerId) {
          return;
        }
        const y = startY + pointer.clientY - event.clientY;
        if (box.matches('[data-wt-timeline-fact]')) {
          const anchor = eventY(box);
          const position = clamp(y, Math.max(0, anchor - 175), Math.min(bottomY, anchor + 175));
          box.style.top = position + 'px';
          box.style.insetInlineStart = labelOffset + Math.abs(position - anchor) + 'px';
        } else {
          const x = startX + direction * (pointer.clientX - event.clientX);
          box.style.insetInlineStart = clamp(x, axisOffset + 2, Math.max(axisOffset + 2, chart.clientWidth - box.offsetWidth)) + 'px';
          updateCursor(box, clamp(y, 0, bottomY));
        }
        redrawOverlay();
      };

      box.setPointerCapture(event.pointerId);
      box.addEventListener('pointermove', move);
      box.addEventListener('lostpointercapture', () => box.removeEventListener('pointermove', move), { once: true });
      event.preventDefault();
    });

    const observer = new ResizeObserver(redrawOverlay);
    observer.observe(chart);
    [...facts, ...cursors].forEach((box) => observer.observe(box));
    redrawOverlay();
  });
}
