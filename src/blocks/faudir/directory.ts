import { useSyncExternalStore } from "@wordpress/element";
import { fetchAllPages } from "./helper";
import type { CustomPersonRESTApi, WPCategory } from "./types";

const CACHE_DURATION_MS = 60_000;

interface DirectoryState<T> {
  data: T[];
  isLoading: boolean;
  error: boolean;
  retry: () => void;
}

/**
 * Share a directory between editor controls, loading only while it is in use.
 * The lifetime starts after the last page arrives and is checked on subscription.
 *
 * @typeParam T - A person or category in the WordPress REST API.
 * @param path - Collection endpoint.
 * @param query - Fields and ordering shared by all subscribers.
 * @returns Stable React subscription and snapshot functions for this collection.
 */
function createDirectory<T>(path: string, query: Record<string, string>) {
  const listeners = new Set<() => void>();
  const loading: DirectoryState<T> = {
    data: [],
    isLoading: true,
    error: false,
    retry,
  };
  let state = loading;
  let freshUntil = 0;
  let request: AbortController | undefined;

  /** Publish one consistent result to all controls using this collection. */
  function publish(next: DirectoryState<T>): void {
    state = next;
    for (const notify of listeners) {
      notify();
    }
  }

  /** Start one request for all mounted controls, ignoring concurrent retries. */
  function retry(): void {
    if (request || !listeners.size) {
      return;
    }
    request = new AbortController();
    const { signal } = request;
    freshUntil = 0;
    publish(loading);

    /**
     * Ignore a late response from an abandoned request, including its failure.
     * An empty array is a successful result and can be reused.
     *
     * @param data - All pages combined, or undefined if any page failed.
     */
    function finish(data?: T[]): void {
      if (signal.aborted) {
        return;
      }
      request = undefined;
      if (data) {
        freshUntil = Date.now() + CACHE_DURATION_MS;
      }
      publish({ data: data ?? [], isLoading: false, error: !data, retry });
    }

    fetchAllPages<T>(path, query, signal).then(finish, () => finish());
  }

  /** Abort only if no control has re-subscribed during React's immediate remount. */
  function abortIfUnused(): void {
    if (!listeners.size) {
      request?.abort();
      request = undefined;
    }
  }

  /**
   * Connect a selector and refresh an expired or previously failed collection.
   *
   * @param notify - React callback for a new snapshot.
   * @returns Cleanup for this selector alone.
   */
  function subscribe(notify: () => void) {
    listeners.add(notify);
    if (Date.now() >= freshUntil) {
      retry();
    }
    return () => {
      listeners.delete(notify);
      if (!listeners.size && request) {
        queueMicrotask(abortIfUnused);
      }
    };
  }

  /** Avoid showing a previous failure or expired results while reopening a control. */
  function getSnapshot(): DirectoryState<T> {
    return !listeners.size && Date.now() >= freshUntil ? loading : state;
  }

  return { subscribe, getSnapshot };
}

const people = createDirectory<CustomPersonRESTApi>("/wp/v2/custom_person", {
  _fields: "id,title,meta,post_language",
  orderby: "title",
  order: "asc",
});
const categories = createDirectory<WPCategory>("/wp/v2/custom_taxonomy", {
  _fields: "name,slug",
});

/** Read the shared, title-sorted list of selectable people and its loading state. */
export function usePeople(): DirectoryState<CustomPersonRESTApi> {
  return useSyncExternalStore(people.subscribe, people.getSnapshot);
}

/** Read the shared category labels and slugs and their loading state. */
export function useCategories(): DirectoryState<WPCategory> {
  return useSyncExternalStore(categories.subscribe, categories.getSnapshot);
}
