import { act } from "react";
import { createRoot } from "react-dom/client";
import apiFetch from "@wordpress/api-fetch";
import PersonSelector from "../../src/blocks/components/PersonSelector";
import CategorySelector from "../../src/blocks/components/CategorySelector";

jest.mock("@wordpress/api-fetch", () => jest.fn());
// The shared components entry also imports unrelated, ESM-only UI controls.
jest.mock("@wordpress/ui", () => ({}));

const previousActEnvironment = globalThis.IS_REACT_ACT_ENVIRONMENT;
const setAttributes = jest.fn();
let container;
let root;
let now = 0;

/**
 * Supply the unparsed response expected by the shared directory hooks.
 *
 * @param {Array} entries People or categories for this selector.
 * @returns {Object} Local, single-page WordPress REST response.
 */
function collection(entries) {
  return {
    headers: { get: () => (entries.length ? "1" : "0") },
    json: async () => entries,
  };
}

/**
 * Enter a query through React's controlled input and read the actual suggestions.
 *
 * @param {string} query Search text as entered into the token field.
 * @returns {HTMLElement[]} Selectable WordPress options.
 */
function suggestions(query) {
  const input = container.querySelector('[role="combobox"]');
  expect(input.disabled).toBe(false);
  act(() => input.focus());
  act(() => {
    // The browser's native setter leaves the change visible to React's value tracker.
    const { set } = Object.getOwnPropertyDescriptor(
      HTMLInputElement.prototype,
      "value",
    );
    set.call(input, query);
    input.dispatchEvent(new Event("input", { bubbles: true }));
  });
  return [...container.querySelectorAll('[role="option"]')];
}

/** Mount each control in a fresh document fixture after the previous cache expired. */
beforeEach(() => {
  globalThis.IS_REACT_ACT_ENVIRONMENT = true;
  now += 120_000;
  jest.spyOn(Date, "now").mockReturnValue(now);
  container = document.body.appendChild(document.createElement("div"));
  root = createRoot(container);
});

/** Release React subscriptions, the mock clock, and all recorded actions. */
afterEach(() => {
  act(() => root.unmount());
  container.remove();
  globalThis.IS_REACT_ACT_ENVIRONMENT = previousActEnvironment;
  jest.restoreAllMocks();
  setAttributes.mockClear();
  apiFetch.mockReset();
});

test.each([
  ["contacts", PersonSelector, { selectedPosts: [12] }],
  ["categories", CategorySelector, { selectedCategory: "staff" }],
])(
  "%s only show the empty notice after a successful retry",
  async (kind, Selector, props) => {
    let fail;
    apiFetch
      .mockReturnValueOnce(
        new Promise((_, reject) => {
          fail = reject;
        }),
      )
      .mockResolvedValueOnce(collection([]));
    await act(async () => {
      root.render(<Selector {...props} setAttributes={setAttributes} />);
    });
    const empty = `There are currently no ${kind} available.`;
    expect(container.querySelector(".components-spinner")).not.toBeNull();
    expect(container.textContent).not.toContain(empty);

    await act(async () => fail(new Error("Unavailable")));
    expect(container.querySelector(".components-spinner")).toBeNull();
    expect(container.textContent).not.toContain(empty);
    const warning = container.querySelector(".components-notice.is-warning");
    expect(warning.textContent).toContain(`Could not load ${kind}.`);
    const retry = warning.querySelector("button");
    expect(retry.textContent).toBe("Retry");

    await act(async () => retry.click());
    expect(apiFetch).toHaveBeenCalledTimes(2);
    expect(container.querySelector(".components-notice.is-warning")).toBeNull();
    expect(
      container.querySelector(".components-notice.is-info").textContent,
    ).toContain(empty);
    expect(setAttributes).not.toHaveBeenCalled();
  },
);

test("choosing one of two equal names updates WordPress and FAUdir IDs together", async () => {
  apiFetch.mockResolvedValueOnce(
    collection([
      {
        id: 12,
        title: { rendered: "Grace Hopper" },
        meta: { person_id: "a123456789" },
      },
      {
        id: 34,
        title: { rendered: "Ada Lovelace" },
        post_language: "de",
        meta: { person_id: "b123456789" },
      },
      {
        id: 56,
        title: { rendered: "Ada Lovelace" },
        post_language: "en",
        meta: { person_id: "c123456789" },
      },
    ]),
  );
  await act(async () => {
    root.render(
      <PersonSelector selectedPosts={[12]} setAttributes={setAttributes} />,
    );
  });
  expect(container.textContent).toContain("Grace Hopper");
  const options = suggestions("Ada");
  expect(options.map((option) => option.textContent)).toEqual([
    "Ada Lovelace [de | b123456789]",
    "Ada Lovelace [en | c123456789]",
  ]);
  act(() => options[1].click());
  expect(setAttributes).toHaveBeenCalledTimes(1);
  expect(setAttributes).toHaveBeenCalledWith({
    selectedPosts: [12, 56],
    selectedPersonIds: ["a123456789", "c123456789"],
  });
});

test("unchecking a person in the list preserves selected posts without FAUdir metadata", async () => {
  apiFetch.mockResolvedValueOnce(
    collection([
      { id: 12, title: { rendered: "Local profile" } },
      {
        id: 34,
        title: { rendered: "Ada Lovelace" },
        meta: { person_id: "b123456789" },
      },
    ]),
  );
  await act(async () => {
    root.render(
      <PersonSelector selectedPosts={[12, 34]} setAttributes={setAttributes} />,
    );
  });
  const open = [...container.querySelectorAll("button")].find(
    (button) => button.textContent === "Or choose by list.",
  );
  act(() => open.click());
  const person = [...document.querySelectorAll('[role="dialog"] label')].find(
    (label) => label.textContent === "Ada Lovelace",
  ).control;
  expect(person.checked).toBe(true);
  act(() => person.click());
  expect(setAttributes).toHaveBeenCalledTimes(1);
  expect(setAttributes).toHaveBeenCalledWith({
    selectedPosts: [12],
    selectedPersonIds: [],
  });
});

test("choosing a decoded category label saves slugs and clears both person selections", async () => {
  apiFetch.mockResolvedValueOnce(
    collection([
      { name: "Staff members", slug: "staff" },
      { name: "Research &amp; Teaching", slug: "research" },
    ]),
  );
  await act(async () => {
    root.render(
      <CategorySelector
        selectedCategory="staff"
        setAttributes={setAttributes}
      />,
    );
  });
  expect(container.textContent).toContain("Staff members");
  const options = suggestions("Research");
  expect(options.map((option) => option.textContent)).toEqual([
    "Research & Teaching",
  ]);
  act(() => options[0].click());
  expect(setAttributes).toHaveBeenCalledTimes(1);
  expect(setAttributes).toHaveBeenCalledWith({
    selectedCategory: "staff, research",
    selectedPosts: [],
    selectedPersonIds: [],
  });
});
