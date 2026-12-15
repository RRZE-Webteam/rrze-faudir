import { act, StrictMode, useEffect } from "react";
import { createRoot } from "react-dom/client";
import apiFetch from "@wordpress/api-fetch";
import { useCategories, usePeople } from "../../src/blocks/faudir/directory";

jest.mock("@wordpress/api-fetch", () => jest.fn());

const previousActEnvironment = globalThis.IS_REACT_ACT_ENVIRONMENT;
let now = 0;
let root;
let results;

/**
 * Capture the most recently committed state of a person selector.
 *
 * @param {Object} props Slot distinguishing controls in the same editor.
 * @returns {null} No visible control is needed to exercise the hook.
 */
function People({ slot = "people" }) {
  const state = usePeople();
  useEffect(() => {
    results[slot] = state;
  }, [slot, state]);
  return null;
}

/** Capture the category selector independently of any person selectors. */
function Categories() {
  const state = useCategories();
  useEffect(() => {
    results.categories = state;
  }, [state]);
  return null;
}

/**
 * Mirror apiFetch with parse disabled on the initial request.
 *
 * @param {Array|Object} data JSON response body.
 * @param {number} pages Total pages reported by WordPress.
 * @returns {Object} Raw response with pagination metadata.
 */
function firstPage(data, pages = 1) {
  return {
    headers: {
      get: (name) => (name === "X-WP-TotalPages" ? String(pages) : null),
    },
    json: async () => data,
  };
}

/** Hold the next REST request until the test supplies a response. */
function deferRequest() {
  let resolve;
  apiFetch.mockReturnValueOnce(
    new Promise((done) => {
      resolve = done;
    }),
  );
  return resolve;
}

/**
 * Commit a new set of visible selectors and flush resolved requests.
 *
 * @param {JSX.Element|null} selectors Controls to display or null to close.
 */
async function render(selectors) {
  await act(async () => root.render(selectors));
}

/** Move past the previous test's cache lifetime without replacing React modules. */
beforeEach(() => {
  globalThis.IS_REACT_ACT_ENVIRONMENT = true;
  now += 120_000;
  jest.spyOn(Date, "now").mockImplementation(() => now);
  results = {};
  root = createRoot(document.createElement("div"));
});

/** Unsubscribe remaining controls and restore the real clock. */
afterEach(() => {
  act(() => root.unmount());
  globalThis.IS_REACT_ACT_ENVIRONMENT = previousActEnvironment;
  jest.restoreAllMocks();
  apiFetch.mockReset();
});

test("people and categories load independently and preserve all pages and requested fields", async () => {
  const people = Array.from({ length: 101 }, (_, id) => ({ id }));
  const categories = [{ name: "Team", slug: "team" }];
  apiFetch
    .mockResolvedValueOnce(firstPage(people.slice(0, 100), 2))
    .mockResolvedValueOnce(people.slice(100))
    .mockResolvedValueOnce(firstPage(categories));
  await render(null);
  expect(apiFetch).not.toHaveBeenCalled();
  await render(<People />);
  expect(apiFetch).toHaveBeenCalledTimes(2);
  expect(results.people).toMatchObject({
    data: people,
    isLoading: false,
    error: false,
  });
  await render(<Categories />);
  expect(results.categories.data).toEqual(categories);
  const requests = apiFetch.mock.calls.map(([{ path }]) => {
    const url = new URL(path, "https://example.org");
    return [url.pathname, Object.fromEntries(url.searchParams)];
  });
  const query = {
    _fields: "id,title,meta,post_language",
    orderby: "title",
    order: "asc",
    per_page: "100",
  };
  expect(requests).toEqual([
    ["/wp/v2/custom_person", { ...query, page: "1" }],
    ["/wp/v2/custom_person", { ...query, page: "2" }],
    [
      "/wp/v2/custom_taxonomy",
      { _fields: "name,slug", per_page: "100", page: "1" },
    ],
  ]);
});

test("simultaneous controls and Strict Mode remounts share the same in-flight request", async () => {
  const resolve = deferRequest();
  await render(
    <StrictMode>
      <People key="block" />
      <People key="inspector" slot="inspector" />
    </StrictMode>,
  );
  expect(results.people).toMatchObject({
    data: [],
    isLoading: true,
    error: false,
  });
  expect(results.inspector).toBe(results.people);
  await render(
    <StrictMode>
      <People key="inspector" slot="inspector" />
    </StrictMode>,
  );
  expect(apiFetch).toHaveBeenCalledTimes(1);
  expect(apiFetch.mock.calls[0][0].signal.aborted).toBe(false);
  await act(async () => resolve(firstPage([{ id: 1 }])));
  expect(results.inspector.data).toEqual([{ id: 1 }]);
});

test("even empty results stay fresh for 60 seconds from completion and refresh only on demand", async () => {
  const resolve = deferRequest();
  await render(<Categories />);
  now += 30_000;
  await act(async () => resolve(firstPage([], 0)));
  await render(null);
  now += 59_999;
  await render(<Categories />);
  expect(results.categories).toMatchObject({
    data: [],
    isLoading: false,
    error: false,
  });
  now += 1;
  await render(<Categories />);
  expect(apiFetch).toHaveBeenCalledTimes(1);
  await render(null);
  const updated = [{ name: "Team", slug: "team" }];
  apiFetch.mockResolvedValueOnce(firstPage(updated));
  await render(<Categories />);
  expect(apiFetch).toHaveBeenCalledTimes(2);
  expect(results.categories.data).toEqual(updated);
});

test("closing the last selector aborts its request and a late response cannot replace a new result", async () => {
  const resolve = deferRequest();
  await render(<People />);
  await render(null);
  expect(apiFetch.mock.calls[0][0].signal.aborted).toBe(true);
  apiFetch.mockResolvedValueOnce(firstPage([{ id: 2 }]));
  await render(<People />);
  await act(async () => resolve(firstPage([{ id: 1 }], 2)));
  expect(results.people.data).toEqual([{ id: 2 }]);
  expect(apiFetch).toHaveBeenCalledTimes(2);
});

test("a failed second page never becomes a partial success and concurrent retries reload from page one", async () => {
  apiFetch
    .mockResolvedValueOnce(firstPage([{ id: 1 }], 2))
    .mockRejectedValueOnce({
      code: "invalid_page_number",
      data: { status: 400 },
    })
    .mockResolvedValueOnce(firstPage([{ id: 2 }]));
  await render(<People />);
  expect(results.people).toMatchObject({
    data: [],
    error: true,
    isLoading: false,
  });
  await act(async () => {
    results.people.retry();
    results.people.retry();
  });
  expect(apiFetch).toHaveBeenCalledTimes(3);
  expect(apiFetch.mock.calls[2][0].path).toBe(apiFetch.mock.calls[0][0].path);
  expect(results.people).toMatchObject({
    data: [{ id: 2 }],
    error: false,
    isLoading: false,
  });
});

test("reopening retries a failed or malformed collection without a cached error", async () => {
  apiFetch
    .mockRejectedValueOnce(new Error("Unavailable"))
    .mockResolvedValueOnce(firstPage({ code: "error" }))
    .mockResolvedValueOnce(firstPage([]));
  await render(<Categories />);
  expect(results.categories.error).toBe(true);
  await render(null);
  await render(<Categories />);
  expect(results.categories.error).toBe(true);
  await render(null);
  await render(<Categories />);
  expect(results.categories.error).toBe(false);
  expect(apiFetch).toHaveBeenCalledTimes(3);
});
