import { act, useState } from "react";
import { createRoot } from "react-dom/client";
import apiFetch from "@wordpress/api-fetch";
import ServerSideRender from "@wordpress/server-side-render";
import ShowHideSelector from "../../src/blocks/components/ShowHideSelector";
import CustomServerSideRender from "../../src/blocks/components/CustomServerSideRender";
import { resetEditorSettings } from "../../src/blocks/faudir/settings";

jest.mock("@wordpress/api-fetch", () => jest.fn());
jest.mock("@wordpress/server-side-render", () => jest.fn(() => null));
// Other WordPress controls import the ESM-only UI package through the shared entry point.
jest.mock("@wordpress/ui", () => ({}));

const setHasFormatDisplayName = jest.fn();
const previousActEnvironment = globalThis.IS_REACT_ACT_ENVIRONMENT;
let container;
let root;

/**
 * Mount the shared setup and inspector controls with a live block attribute store.
 *
 * @param {Object} props Initial display and format of the block.
 * @returns {JSX.Element} Interactive controls and live preview.
 */
function CardEditor({ display, selectedFormat }) {
  const [attributes, update] = useState({
    display,
    selectedFormat,
    selectedPosts: display === "person" ? [12] : [],
    orgid: display === "org" ? "6f44f3fb31" : "",
    selectedPersonIds: [],
    identifier: "",
    selectedFields: ["image", "displayname"],
    cardLayout: "grid",
    cardAlignment: "center",
    roundImage: false,
  });
  return (
    <>
      <ShowHideSelector
        attributes={attributes}
        setAttributes={(changes) => update((old) => ({ ...old, ...changes }))}
        setHasFormatDisplayName={setHasFormatDisplayName}
      />
      <CustomServerSideRender attributes={attributes} />
    </>
  );
}

/**
 * Supply only settings and preview responses, leaving the WordPress controls interactive.
 *
 * @param {boolean} elemental Whether the theme supports card options.
 * @param {string} display Person or organization.
 * @param {string} selectedFormat Selected layout.
 */
async function renderEditor(elemental, display, selectedFormat) {
  apiFetch.mockResolvedValue({
    is_fau_elemental: elemental,
    avaible_fields_byformat: {
      card: ["image", "displayname"],
      compact: ["image", "displayname"],
    },
    available_fields: { image: "Image" },
  });
  await act(async () => {
    root.render(
      <CardEditor display={display} selectedFormat={selectedFormat} />,
    );
  });
}

/**
 * Resolve a control through its visible, associated WordPress label.
 *
 * @param {string} label Expected visible label.
 * @returns {HTMLElement|undefined} The control or undefined when it is hidden.
 */
function control(label) {
  return [...container.querySelectorAll("label")].find(
    (element) => element.textContent === label,
  )?.control;
}

/**
 * Change a select through the same event that updates the block in Gutenberg.
 *
 * @param {string} label Visible label of the select.
 * @param {string} value Stored option value.
 */
function selectOption(label, value) {
  const select = control(label);
  act(() => {
    select.value = value;
    select.dispatchEvent(new Event("change", { bubbles: true }));
  });
}

/** Read the latest attributes submitted to the block renderer. */
function preview() {
  return ServerSideRender.mock.calls.at(-1)[0].attributes;
}

/** Give each test a separate WordPress control tree. */
beforeEach(() => {
  globalThis.IS_REACT_ACT_ENVIRONMENT = true;
  container = document.body.appendChild(document.createElement("div"));
  root = createRoot(container);
});

/** Unmount React effects and isolate subsequent tests from recorded requests. */
afterEach(() => {
  act(() => root.unmount());
  resetEditorSettings();
  container.remove();
  globalThis.IS_REACT_ACT_ENVIRONMENT = previousActEnvironment;
  jest.clearAllMocks();
});

test("card preferences reach the preview independently of visible fields", async () => {
  await renderEditor(true, "person", "card");
  expect(apiFetch).toHaveBeenCalledTimes(1);
  const round = control("Round profile image");
  expect(control("Card layout").value).toBe("grid");
  expect(round.checked).toBe(false);
  selectOption("Card layout", "horizontal");
  expect(preview()).toMatchObject({
    cardLayout: "horizontal",
    roundImage: false,
  });
  act(() => round.click());
  expect(preview()).toMatchObject({
    cardLayout: "horizontal",
    roundImage: true,
    selectedFields: ["image", "displayname"],
  });
  act(() => control("Image").click());
  expect(round.disabled).toBe(true);
  act(() => control("Image").click());
  expect(round.disabled).toBe(false);
  expect(round.checked).toBe(true);
});

test("grid alignment reaches the preview and survives a layout switch", async () => {
  await renderEditor(true, "person", "card");
  expect(control("Card alignment").value).toBe("center");
  selectOption("Card alignment", "left");
  expect(preview()).toMatchObject({
    cardAlignment: "left",
    cardLayout: "grid",
    selectedFields: ["image", "displayname"],
  });
  selectOption("Card layout", "horizontal");
  expect(control("Card alignment")).toBeUndefined();
  selectOption("Card layout", "grid");
  expect(control("Card alignment").value).toBe("left");
  selectOption("Card alignment", "center");
  expect(preview().cardAlignment).toBe("center");
});

test.each([
  [false, "person", "card"],
  [true, "person", "compact"],
  [true, "person", "list"],
  [true, "person", "table"],
  [true, "person", "page"],
  [true, "org", "card"],
])(
  "hide card options for Elemental=%s, %s/%s",
  async (theme, display, format) => {
    await renderEditor(theme, display, format);
    expect(control("Card layout")).toBeUndefined();
    expect(control("Card alignment")).toBeUndefined();
    expect(control("Round profile image")).toBeUndefined();
  },
);
