import { ShiftActivity } from '../../../../api/types';

// Validated categorical palette (light surface), in its fixed order. Used for
// the report's own series, and for activities that have no color of their own.
export const SERIES = [
  '#257de0', // blue
  '#f47230', // orange
  '#00b894', // aqua
  '#f2a600', // yellow
  '#ee7fac', // magenta
  '#008a17', // green
  '#6a4ce2', // violet
  '#ec4647', // red
];

export const PLANNED_COLOR = SERIES[0];
export const WORKED_COLOR = SERIES[1];
export const OVERTIME_COLOR = SERIES[6];
export const FILLED_COLOR = SERIES[0];
export const OPEN_COLOR = '#d9d9d9';

/**
 * The color of an activity follows the activity, never its rank in a chart:
 * the one set in the catalog, else the palette slot of its position in the
 * catalog (stable whatever the filters), else a hash of the slug for activities
 * that have since been deleted.
 */
export function reportActivityColor(
  slug: string,
  activities: ShiftActivity[] | undefined,
): string {
  const index = activities?.findIndex(a => a.slug === slug) ?? -1;

  if (index >= 0) {
    return activities![index].color || SERIES[index % SERIES.length];
  }

  let hash = 0;
  for (let i = 0; i < slug.length; i++) {
    hash = (hash * 31 + slug.charCodeAt(i)) | 0;
  }

  return SERIES[Math.abs(hash) % SERIES.length];
}
