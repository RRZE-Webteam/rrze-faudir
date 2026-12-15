import { act, useCallback, useState } from "react";
import { createRoot } from "react-dom/client";
import apiFetch from "@wordpress/api-fetch";
import Edit from "../../src/blocks/faudir/edit";
import { resetEditorSettings } from "../../src/blocks/faudir/settings";

// Keep the WordPress renderer (including cancellation, HTML and debounce) real.
jest.mock("@wordpress/api-fetch", () => jest.fn());
jest.mock("@wordpress/blocks", () => ({
  sanitizeBlockAttributes: (_name, attributes) => attributes,
}));
jest.mock("@wordpress/data", () => ({ useSelect: () => null }));
jest.mock("@wordpress/block-editor", () => ({
  useBlockProps: () => ({}),
  BlockControls: () => null,
  InspectorControls: () => null,
}));
jest.mock("@wordpress/components", () => ({
  ToolbarGroup: "div",
  ToolbarItem: "div",
  ToolbarButton: "button",
  PanelBody: "div",
  __experimentalToggleGroupControl: "div",
  __experimentalToggleGroupControlOption: "div",
  Placeholder: "div",
  ProgressBar: "progress",
  __experimentalSpacer: ({ children }) => children,
  __experimentalHeading: "h2",
}));
jest.mock("../../src/blocks/components/CustomPlaceholder", () => ({
  __esModule: true,
  default: ({ isAppearancePanelOpen, setIsAppearancePanelOpen }) => (
    <button onClick={() => setIsAppearancePanelOpen(!isAppearancePanelOpen)}>
      {isAppearancePanelOpen ? "Appearance" : "Data"}
    </button>
  ),
}));
jest.mock("../../src/scss/rrze-faudir.scss", () => ({}));
jest.mock("../../src/blocks/faudir/editor.scss", () => ({}));

const previousActEnvironment = globalThis.IS_REACT_ACT_ENVIRONMENT;
const originalObserver = window.IntersectionObserver;
const person = {
  display: "person",
  selectedFormat: "compact",
  selectedFields: ["displayname"],
  selectedPosts: [12],
  initialSetup: false,
};
let container;
let root;

/**
 * Apply updates from the block while permitting the parent to change attributes.
 *
 * @param {Object} props Attributes and selection controlled by the editor.
 * @returns {JSX.Element} Editable block with its live preview.
 */
function Block({ attributes, isSelected }) {
  const [updates, setUpdates] = useState({});
  const setAttributes = useCallback((changes) => {
    setUpdates((previous) => ({ ...previous, ...changes }));
  }, []);
  return (
    <Edit
      attributes={{ ...attributes, ...updates }}
      setAttributes={setAttributes}
      isSelected={isSelected}
    />
  );
}

/**
 * Advance the WordPress renderer's timer and flush any resolved requests.
 *
 * @param {number} ms Elapsed time in the editor.
 */
async function tick(ms = 0) {
  await act(async () => {
    jest.advanceTimersByTime(ms);
  });
}

/**
 * Commit a Gutenberg render without unmounting the existing block.
 *
 * @param {Object} changes Overrides for this render.
 * @param {boolean} isSelected Whether the block is being edited.
 */
async function render(changes = {}, isSelected = false) {
  await act(async () => {
    root.render(
      <Block attributes={{ ...person, ...changes }} isSelected={isSelected} />,
    );
  });
  await tick();
}

/** Hold the next REST request until its response or cancellation. */
function delayRequest() {
  let resolve;
  apiFetch.mockImplementationOnce(
    ({ signal }) =>
      new Promise((done, reject) => {
        resolve = done;
        signal?.addEventListener("abort", () =>
          reject(new DOMException("Aborted", "AbortError")),
        );
      }),
  );
  return (value) => resolve(value);
}

/** Start with a blank editor and a fresh settings cache. */
beforeEach(() => {
  globalThis.IS_REACT_ACT_ENVIRONMENT = true;
  jest.useFakeTimers();
  container = document.body.appendChild(document.createElement("div"));
  root = createRoot(container);
  apiFetch.mockResolvedValue({ rendered: "<p>Profile A</p>" });
});

/** Release observers, cached settings, pending requests and timers. */
afterEach(() => {
  act(() => root.unmount());
  container.remove();
  resetEditorSettings();
  window.IntersectionObserver = originalObserver;
  globalThis.IS_REACT_ACT_ENVIRONMENT = previousActEnvironment;
  apiFetch.mockReset();
  jest.useRealTimers();
});

test("five rapid edits refresh once and keep the last preview visible", async () => {
  await render();
  expect(container.textContent).toBe("Profile A");
  const finish = delayRequest();
  for (let i = 1; i <= 5; i++) {
    await render({ role: "role" + i });
    await tick(50);
  }
  expect(apiFetch).toHaveBeenCalledTimes(1);
  await tick(450);
  expect(apiFetch).toHaveBeenCalledTimes(2);
  expect(apiFetch.mock.calls[1][0].path).toContain("role5");
  expect(container.textContent).toContain("Profile A");
  expect(container.querySelector('[role="status"]').textContent).toBe(
    "Updating…",
  );
  await act(async () => finish({ rendered: "<p>Profile B</p>" }));
  expect(container.textContent).toBe("Profile B");
});

test("loading, switching setup steps and finishing use the same request", async () => {
  window.IntersectionObserver = jest.fn();
  const finish = delayRequest();
  await render({ initialSetup: true });
  expect(container.textContent).toContain("The preview is loading…");
  act(() => container.querySelector("button").click());
  expect(container.textContent).toContain("Appearance");
  await render();
  await tick(1000);
  expect(window.IntersectionObserver).not.toHaveBeenCalled();
  expect(apiFetch).toHaveBeenCalledTimes(1);
  await act(async () => finish({ rendered: "<p>Result</p>" }));
  expect(container.textContent).toBe("Result");
});

test.each(["scroll", "selection"])(
  "activate an offscreen block once via %s",
  async (event) => {
    const disconnect = jest.fn();
    const observe = jest.fn();
    window.IntersectionObserver = jest.fn(() => ({ disconnect, observe }));
    await render();
    const [notify, options] = window.IntersectionObserver.mock.calls[0];
    expect(options.root).toBe(container.ownerDocument);
    expect(options.rootMargin).toBe("600px 0px");
    expect(observe).toHaveBeenCalledWith(
      container.querySelector(".rrze-faudir-preview-deferred"),
    );
    act(() => notify([{ isIntersecting: false }]));
    expect(apiFetch).not.toHaveBeenCalled();
    if (event === "scroll") {
      act(() => notify([{ isIntersecting: true }]));
      await tick();
    } else {
      await render({}, true);
    }
    expect(disconnect).toHaveBeenCalled();
    await render();
    await tick(600);
    expect(apiFetch).toHaveBeenCalledTimes(1);
    expect(window.IntersectionObserver).toHaveBeenCalledTimes(1);
    expect(container.textContent).toBe("Profile A");
  },
);

test("ignore empty sources and person-only fields in organization mode", async () => {
  await render({
    selectedPosts: [],
    identifier: "  ",
    selectedCategory: " ",
    role: "",
  });
  expect(container.textContent).toContain("Select a person");
  await render({ display: "org", role: "Head" });
  expect(container.textContent).toContain("Select an organization");
  expect(apiFetch).not.toHaveBeenCalled();
  await render({ display: "org", orgid: "organization" });
  expect(apiFetch).toHaveBeenCalledTimes(1);
});

test.each([
  { role: "Head" },
  { selectedCategory: "team" },
  { identifier: "abc" },
  { selectedPersonIds: ["abc"] },
  { orgnr: "123" },
])("accept person source %p without post IDs", async (source) => {
  await render({ selectedPosts: [], ...source });
  expect(apiFetch).toHaveBeenCalledTimes(1);
  expect(container.textContent).toBe("Profile A");
});

test("wait for compatible defaults before the first preview", async () => {
  const finish = delayRequest();
  await render({ selectedFields: [] });
  expect(apiFetch).toHaveBeenCalledTimes(1);
  expect(apiFetch.mock.calls[0][0].path).toContain("rrze_faudir_options");
  await act(async () =>
    finish({
      show_output_fields_person_default: ["displayname", "email"],
      avaible_fields_byformat: { compact: ["displayname"] },
    }),
  );
  await tick();
  await tick(600);
  expect(apiFetch).toHaveBeenCalledTimes(2);
  const { path } = apiFetch.mock.calls[1][0];
  expect(path).toContain("displayname");
  expect(path).not.toContain("email");
});

test("abort a slow preview, handle a failure and recover on the next change", async () => {
  const finish = delayRequest();
  await render();
  const { signal } = apiFetch.mock.calls[0][0];
  apiFetch.mockRejectedValueOnce(new Error("Unavailable"));
  await render({ selectedPosts: [21] });
  await tick(500);
  expect(signal.aborted).toBe(true);
  expect(container.textContent).toContain("Unavailable");
  await render({ selectedPosts: [33] });
  await tick(500);
  await act(async () => finish({ rendered: "Outdated" }));
  expect(container.textContent).toBe("Profile A");
});

test("late defaults cannot overwrite a user's selection or trigger another preview", async () => {
  const finish = delayRequest();
  await render({ selectedFields: [] });
  await render({ selectedFields: ["phone"] });
  await act(async () =>
    finish({ show_output_fields_person_default: ["email"] }),
  );
  await tick(600);
  expect(apiFetch).toHaveBeenCalledTimes(2);
  expect(apiFetch.mock.calls[1][0].path).toContain("phone");
});

test("clearing the final field keeps the selection empty without reloading settings", async () => {
  await render();
  await render({ selectedFields: [] });
  await tick(500);
  expect(apiFetch).toHaveBeenCalledTimes(2);
  expect(apiFetch.mock.calls[1][0].path).toContain("/block-renderer/");
  expect(apiFetch.mock.calls[1][0].path).not.toContain("displayname");
});
