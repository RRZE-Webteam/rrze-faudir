import { act } from "react";
import { createRoot } from "react-dom/client";
import apiFetch from "@wordpress/api-fetch";
import FormatSelector from "../../src/blocks/components/FormatSelector";
import ShowHideSelector from "../../src/blocks/components/ShowHideSelector";
import {
  getEditorSettings,
  resetEditorSettings,
} from "../../src/blocks/faudir/settings";

jest.mock("@wordpress/api-fetch", () => jest.fn());
jest.mock("@wordpress/ui", () => ({}));

const settings = {
  avaible_fields_byformat: {
    compact: ["displayname", "phone", "image", "format_displayname"],
    list: ["displayname", "phone"],
    "org-default": ["name", "phone"],
  },
  format_names: { compact: "Compact", list: "List", "org-default": "Office" },
  available_fields: { phone: "Telephone" },
  available_fields_org: { phone: "Office phone" },
};
const person = {
  display: "person",
  selectedFormat: "compact",
  selectedFields: ["phone", "image", "displayname"],
};
const setAttributes = jest.fn();
const setHasFormatDisplayName = jest.fn();
const previousActEnvironment = globalThis.IS_REACT_ACT_ENVIRONMENT;
let container;
let root;

/**
 * Mount the two consumers together as in setup and the inspector.
 *
 * @param {Object} attributes Current block configuration.
 * @returns {Promise<void>} Completion of the React update.
 */
async function renderControls(attributes) {
  await act(async () => {
    root.render(
      <>
        <FormatSelector attributes={attributes} setAttributes={setAttributes} />
        <ShowHideSelector
          attributes={attributes}
          setAttributes={setAttributes}
          setHasFormatDisplayName={setHasFormatDisplayName}
        />
      </>,
    );
  });
}

/** Create an isolated document fixture. */
beforeEach(() => {
  globalThis.IS_REACT_ACT_ENVIRONMENT = true;
  container = document.body.appendChild(document.createElement("div"));
  root = createRoot(container);
  apiFetch.mockResolvedValue(settings);
});

/** Dispose of both the controls and their editor-scoped settings. */
afterEach(() => {
  act(() => root.unmount());
  container.remove();
  globalThis.IS_REACT_ACT_ENVIRONMENT = previousActEnvironment;
  resetEditorSettings();
  jest.clearAllMocks();
});

test("pending and successful settings requests are shared, failed requests can be retried", async () => {
  apiFetch.mockRejectedValueOnce(new Error("Unavailable"));
  const first = getEditorSettings();
  expect(getEditorSettings()).toBe(first);
  await expect(first).rejects.toThrow("Unavailable");
  await expect(getEditorSettings()).resolves.toBe(settings);
  await renderControls(person);
  expect(apiFetch).toHaveBeenCalledTimes(2);
  expect(setAttributes).not.toHaveBeenCalled();
});

test("a format change keeps compatible fields in the saved order in a single update", async () => {
  await renderControls(person);
  expect(setHasFormatDisplayName).toHaveBeenLastCalledWith(true);
  const selector = container.querySelector("select");
  act(() => {
    selector.value = "list";
    selector.dispatchEvent(new Event("change", { bubbles: true }));
  });
  const change = {
    selectedFormat: "list",
    selectedFields: ["phone", "displayname"],
  };
  expect(setAttributes).toHaveBeenCalledWith(change);
  await renderControls({ ...person, ...change });
  expect(setHasFormatDisplayName).toHaveBeenLastCalledWith(false);
  expect(setAttributes).toHaveBeenCalledTimes(1);
  expect(apiFetch).toHaveBeenCalledTimes(1);
});

/** Hold the next settings response until the test finishes changing the controls. */
function delaySettings() {
  let resolve;
  apiFetch.mockReturnValueOnce(
    new Promise((done) => {
      resolve = done;
    }),
  );
  return resolve;
}

test("closing the panel does not cancel other consumers or write to the block", async () => {
  const resolve = delaySettings();
  await renderControls({ ...person, selectedFormat: "missing" });
  act(() => root.render(null));
  const pending = getEditorSettings();
  await act(async () => resolve(settings));
  await expect(pending).resolves.toBe(settings);
  expect(setAttributes).not.toHaveBeenCalled();
  expect(setHasFormatDisplayName).not.toHaveBeenCalled();
  expect(apiFetch).toHaveBeenCalledTimes(1);
});

test("a pending request resolves against the latest display and fields", async () => {
  const resolve = delaySettings();
  await renderControls(person);
  await renderControls({
    ...person,
    display: "org",
    selectedFields: ["name", "image"],
  });
  expect(setAttributes).not.toHaveBeenCalled();
  await act(async () => resolve(settings));
  expect(setAttributes).toHaveBeenCalledTimes(1);
  expect(setAttributes).toHaveBeenCalledWith({
    selectedFormat: "default",
    selectedFields: ["name"],
  });
  await renderControls({
    display: "org",
    selectedFormat: "default",
    selectedFields: ["name"],
  });
  expect(container.textContent).toContain("Office phone");
  expect(container.textContent).not.toContain("Telephone");
  expect(apiFetch).toHaveBeenCalledTimes(1);
});
