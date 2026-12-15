import { act } from "react";
import { createRoot } from "react-dom/client";
import apiFetch from "@wordpress/api-fetch";
import Edit from "../../src/blocks/service/edit";
import metadata from "../../src/blocks/service/block.json";

jest.mock("@wordpress/api-fetch", () => jest.fn());
jest.mock("@wordpress/block-editor", () => ({
  useBlockProps: () => ({}),
  BlockControls: () => null,
  InspectorControls: () => null,
}));
jest.mock("@wordpress/ui", () => ({}));
jest.mock("../../src/blocks/service/editor.scss", () => ({}));

const previousActEnvironment = globalThis.IS_REACT_ACT_ENVIRONMENT;
const imageURL = "https://example.org/campus.jpg";
let container;
let root;

/** Mount the preview with a local directory response lacking a postal code. */
beforeEach(() => {
  globalThis.IS_REACT_ACT_ENVIRONMENT = true;
  container = document.body.appendChild(document.createElement("div"));
  root = createRoot(container);
  apiFetch.mockResolvedValue({
    data: {
      name: "Student Advice",
      content: [
        { type: "text", text: { de: "First paragraph" } },
        { type: "text", text: { de: "Second paragraph" } },
      ],
      address: {
        street: "Campus 1",
        phone: "+49 1234",
        mail: "advice@example.org",
        url: "https://example.org/advice/",
      },
      officeHours: [{ weekday: 1, from: "10:00", to: "16:00" }],
    },
  });
});

/** Release preview effects and restore the test environment. */
afterEach(() => {
  act(() => root.unmount());
  container.remove();
  globalThis.IS_REACT_ACT_ENVIRONMENT = previousActEnvironment;
  apiFetch.mockReset();
});

/**
 * Render independent blocks for the same organization in a single editor.
 *
 * @param {...Object} blocks Image and field overrides per block.
 * @returns {Promise<HTMLElement[]>} Service cards after the REST request resolves.
 */
async function preview(...blocks) {
  await act(async () => {
    root.render(
      blocks.map((attributes, index) => (
        <Edit
          key={index}
          clientId={`block-${index}`}
          attributes={{
            orgid: "b987654321",
            visibleFields: metadata.attributes.visibleFields.default,
            ...attributes,
          }}
          setAttributes={jest.fn()}
        />
      )),
    );
  });
  return [...container.querySelectorAll("article")];
}

test("each service card and section references its own heading", async () => {
  const cards = await preview({ imageURL }, { imageURL });
  expect(cards).toHaveLength(2);
  for (const card of cards) {
    expect(card.querySelector("figure img").src).toBe(imageURL);
    expect(card.querySelector("h2").textContent).toBe("Student Advice");
    expect(
      [...card.querySelectorAll("header p")].map((p) => p.textContent),
    ).toEqual(["First paragraph", "Second paragraph"]);
    expect(card.querySelectorAll("section")).toHaveLength(3);
    for (const region of [card, ...card.querySelectorAll("section")]) {
      const heading = region.querySelector("h2, h3");
      expect(heading.id).toBeTruthy();
      expect(region.getAttribute("aria-labelledby")).toBe(heading.id);
      expect(document.getElementById(heading.id)).toBe(heading);
    }
    expect(card.querySelector("address").textContent).toBe("Campus 1");
    const hours = card.querySelector(".hours-section .hour-list li");
    expect(hours.querySelector(".weekday").textContent.trim()).toBe("Monday:");
    expect(hours.querySelector(".daytime").textContent).toBe("10:00 – 16:00");
    const links = card.querySelectorAll(".contact-section .contact-address a");
    expect([...links].map((link) => link.getAttribute("href"))).toEqual([
      "tel:+491234",
      "mailto:advice@example.org",
      "https://example.org/advice/",
    ]);
  }
});

test("hidden title and missing address leave only the selected contact", async () => {
  const [card] = await preview({ imageURL, visibleFields: ["zip", "mail"] });
  expect(card.hasAttribute("aria-labelledby")).toBe(false);
  expect(card.querySelector("header, h2")).toBeNull();
  expect(card.querySelectorAll("section")).toHaveLength(1);
  expect(card.querySelectorAll("a")).toHaveLength(1);
  expect(card.querySelector(".contact-section a").getAttribute("href")).toBe(
    "mailto:advice@example.org",
  );
});

test("the text-only variant keeps its address without a figure", async () => {
  const [card] = await preview({ visibleFields: ["name", "street"] });
  expect(card.classList.contains("no_image")).toBe(true);
  expect(card.querySelector("figure, img")).toBeNull();
  expect(card.querySelectorAll("section")).toHaveLength(1);
  expect(card.querySelector("address").textContent).toBe("Campus 1");
});
