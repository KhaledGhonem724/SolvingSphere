type Value = string | boolean | number[];

/** Query parameters without the filters that are not set. */
export const activeFilters = (filters: Record<string, Value>) =>
    Object.fromEntries(
        Object.entries(filters)
            .filter(([, value]) => (Array.isArray(value) ? value.length > 0 : value))
            .map(([key, value]) => [key, value === true ? 1 : value]),
    ) as Record<string, string | number | number[]>;
