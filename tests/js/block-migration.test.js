import {
  getCategories,
  parse,
  registerBlockType,
  serialize,
  setCategories,
  unregisterBlockType,
} from "@wordpress/blocks";
import metadata from "../../src/blocks/faudir/block.json";
import deprecated from "../../src/blocks/faudir/deprecated";
import save from "../../src/blocks/faudir/save";

const categories = getCategories();

/** Register the production parser schema and migration without mounting the editor UI. */
beforeAll(() => {
  setCategories([...categories, { slug: "fau", title: "FAU" }]);
  registerBlockType(metadata, { save, deprecated });
});

/** Remove the registration from the shared WordPress block store. */
afterAll(() => {
  unregisterBlockType(metadata.name);
  setCategories(categories);
});

/**
 * Read the stored comment through Gutenberg, save the block and reopen it.
 *
 * @param {Object} stored Attributes as they appeared in the post content.
 * @param {Object} expected Attributes that must survive each read.
 */
function checkRoundTrip(stored, expected) {
  const comment = `<!-- wp:rrze-faudir/block ${JSON.stringify(stored)} /-->`;
  const [opened] = parse(comment);
  expect(opened.isValid).toBe(true);
  expect(opened.attributes).toMatchObject(expected);
  const [reopened] = parse(serialize([opened]));
  expect(reopened.isValid).toBe(true);
  expect(reopened.attributes).toEqual(opened.attributes);
}

// Anonymized second FAUdir block from the published MAMP test page 5722.
const organization = {
  selectedFormat: "card",
  selectedFields: [
    "image",
    "displayName",
    "jobTitle",
    "email",
    "phone",
    "socialmedia",
  ],
  display: "org",
  orgid: "a123456789",
};

test.each([
  [
    "person card without appearance preferences",
    { selectedFormat: "card" },
    {
      selectedFormat: "card",
      cardLayout: "grid",
      cardAlignment: "center",
      roundImage: false,
    },
  ],
  [
    "left-aligned grid",
    { selectedFormat: "card", cardAlignment: "left" },
    { selectedFormat: "card", cardLayout: "grid", cardAlignment: "left" },
  ],
  [
    "left-aligned grid with legacy post IDs",
    { selectedFormat: "card", selectedPosts: ["42"], cardAlignment: "left" },
    { selectedPosts: [42], cardAlignment: "left", initialSetup: true },
  ],
  [
    "horizontal card with a round image",
    { selectedFormat: "card", cardLayout: "horizontal", roundImage: true },
    { selectedFormat: "card", cardLayout: "horizontal", roundImage: true },
  ],
  [
    "card preferences alongside legacy post IDs",
    {
      selectedFormat: "card",
      selectedPosts: ["42"],
      cardLayout: "horizontal",
      roundImage: true,
    },
    {
      selectedPosts: [42],
      cardLayout: "horizontal",
      roundImage: true,
      initialSetup: true,
    },
  ],
  [
    "organization on page 5722",
    organization,
    { ...organization, initialSetup: true },
  ],
  [
    "organization in descending order",
    { ...organization, order: "desc" },
    { ...organization, order: "desc", initialSetup: true },
  ],
  [
    "current person in setup mode",
    { selectedPosts: [42] },
    { selectedPosts: [42], initialSetup: true },
  ],
  [
    "configured person",
    { selectedPosts: [42], initialSetup: false },
    { selectedPosts: [42], initialSetup: false },
  ],
  [
    "historical compact format",
    { selectedFormat: "kompakt" },
    {
      selectedFormat: "compact",
      initialSetup: false,
      cardLayout: "grid",
      cardAlignment: "center",
      roundImage: false,
    },
  ],
  [
    "historical post IDs",
    { selectedPosts: ["42", "8"] },
    { selectedPosts: [42, 8], initialSetup: false },
  ],
  [
    "mixed organization in setup mode",
    {
      ...organization,
      order: "desc",
      selectedPosts: [42, "8"],
      initialSetup: true,
    },
    {
      ...organization,
      order: "desc",
      selectedPosts: [42, 8],
      initialSetup: true,
    },
  ],
  [
    "mixed organization with implicit setup",
    { ...organization, selectedFormat: "kompakt" },
    { ...organization, selectedFormat: "compact", initialSetup: true },
  ],
  [
    "mixed organization with completed setup",
    { ...organization, selectedFormat: "kompakt", initialSetup: false },
    { ...organization, selectedFormat: "compact", initialSetup: false },
  ],
])("%s survives saving and reopening", (_label, stored, expected) => {
  checkRoundTrip(stored, expected);
});
