import apiFetch from "@wordpress/api-fetch";
import { addQueryArgs } from "@wordpress/url";

/**
 * Fetch all results from a paginated WordPress REST API endpoint.
 *
 * The WordPress REST API limits requests to a maximum of 100 items per page.
 * This utility automatically requests subsequent pages until all items have been retrieved,
 * concatenates them, and returns the full result set.
 *
 * @typeParam T - The item type returned by the endpoint.
 * @param path - The REST API endpoint path (e.g. `/wp/v2/posts`).
 * @param query - Query parameters to include with each request.
 * @param signal - Abort signal to cancel the request loop early.
 * @param perPage - Number of items to fetch per page. Defaults to 100.
 * @returns A promise that resolves with an array of all items across all pages.
 * @throws If a request fails, is cancelled, or a page is missing or malformed.
 */
export async function fetchAllPages<T>(
  path: string,
  query: Record<string, string | number | boolean | undefined> = {},
  signal?: AbortSignal,
  perPage = 100,
): Promise<T[]> {
  const firstPath = addQueryArgs(path, {
    ...query,
    per_page: perPage,
    page: 1,
  });

  const res = await apiFetch({
    path: firstPath,
    parse: false,
    signal,
  });
  signal?.throwIfAborted();
  const totalPages = Number(res.headers.get("X-WP-TotalPages") ?? 1);
  const firstPage: unknown = await res.json();
  if (
    !Number.isSafeInteger(totalPages) ||
    totalPages < 0 ||
    !Array.isArray(firstPage) ||
    (totalPages > 1 && !firstPage.length)
  ) {
    throw new Error("Invalid REST collection response.");
  }
  const all: T[] = [...firstPage];

  for (let page = 2; page <= totalPages; page += 1) {
    signal?.throwIfAborted();
    const pagePath = addQueryArgs(path, { ...query, per_page: perPage, page });
    // Even a 400 for a page announced by WordPress invalidates the whole list.
    const data = await apiFetch<T[]>({ path: pagePath, signal });
    if (!Array.isArray(data) || !data.length) {
      throw new Error("Missing REST collection page.");
    }
    all.push(...data);
  }

  signal?.throwIfAborted();
  return all;
}
