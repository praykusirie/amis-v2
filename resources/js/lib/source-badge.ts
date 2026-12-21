export type ReportSource = 'frozen' | 'live' | null;

/** The header badge shows only once the data source is known. A missing class or a problem message is not a source. */
export const badgeFor = (source: ReportSource): 'frozen' | 'live' | null => (source === 'frozen' || source === 'live' ? source : null);
