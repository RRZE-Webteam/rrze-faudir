import { BlockDeprecation } from "@wordpress/blocks";
import type { FaudirBlockAttributes } from "./types";

interface AttributesV1 extends Record<string, unknown> {
  selectedCategory: string;
  selectedPosts: (string | number)[];
  selectedPersonIds: string[];
  selectedFormat: string;
  cardLayout?: FaudirBlockAttributes["cardLayout"];
  cardAlignment?: FaudirBlockAttributes["cardAlignment"];
  roundImage?: boolean;
  selectedFields: string[];
  role: string;
  orgnr: string;
  url: string;
  showCategory: boolean;
  showPosts: boolean;
  sort: string;
  format_displayname: string;
  identifier: string;
  initialSetup?: boolean;
  display?: "person" | "org";
  orgid?: string;
  order?: string;
}

/**
 * Detect a WordPress post ID saved as text by older block versions.
 *
 * @param value - An entry in the serialized post selection.
 * @returns Whether the entry uses the legacy ID representation.
 */
function isLegacyPostId(value: unknown): boolean {
  return typeof value === "string" && /^\d+$/.test(value);
}

/**
 * Normalize legacy fields while retaining card preferences written by newer editors.
 *
 * @param attributes - Attributes parsed with the historical block schema.
 * @returns Current attributes suitable for the next editor save.
 */
function migrateV2_2_11(
  attributes: Record<string, unknown>,
): FaudirBlockAttributes {
  const previousAttributes = attributes as AttributesV1;
  const hasModernSettings =
    previousAttributes.cardLayout !== undefined ||
    previousAttributes.cardAlignment !== undefined ||
    previousAttributes.roundImage !== undefined ||
    previousAttributes.display !== undefined ||
    previousAttributes.orgid !== undefined ||
    previousAttributes.order !== undefined;

  return {
    ...previousAttributes,
    selectedPosts: previousAttributes.selectedPosts
      .filter((id) => typeof id === "number" || isLegacyPostId(id))
      .map(Number)
      .filter(Number.isFinite),
    selectedFormat:
      previousAttributes.selectedFormat === "kompakt"
        ? "compact"
        : previousAttributes.selectedFormat,
    cardLayout: previousAttributes.cardLayout ?? "grid",
    cardAlignment: previousAttributes.cardAlignment ?? "center",
    roundImage: previousAttributes.roundImage ?? false,
    initialSetup: previousAttributes.initialSetup ?? hasModernSettings,
    order: previousAttributes.order ?? "asc",
    display: previousAttributes.display ?? "person",
    orgid: previousAttributes.orgid ?? "",
  };
}

const deprecated: BlockDeprecation<FaudirBlockAttributes>[] = [
  {
    attributes: {
      selectedCategory: {
        type: "string",
        default: "",
      },
      selectedPosts: {
        type: "array",
        default: [],
      },
      selectedPersonIds: {
        type: "array",
        default: [],
      },
      selectedFormat: {
        type: "string",
        default: "kompakt",
      },
      selectedFields: {
        type: "array",
        default: [],
      },
      role: {
        type: "string",
        default: "",
      },
      orgnr: {
        type: "string",
        default: "",
      },
      url: {
        type: "string",
        default: "",
      },
      showCategory: {
        type: "boolean",
        default: false,
      },
      showPosts: {
        type: "boolean",
        default: false,
      },
      sort: {
        type: "string",
        default: "familyName",
      },
      format_displayname: {
        type: "string",
        default: "",
      },
      identifier: {
        type: "string",
        default: "",
      },
      // Gutenberg only passes fields declared here to the migration.
      cardLayout: { type: "string", enum: ["grid", "horizontal"] },
      cardAlignment: { type: "string", enum: ["center", "left"] },
      roundImage: { type: "boolean" },
      initialSetup: { type: "boolean" },
      display: { type: "string", enum: ["person", "org"] },
      orgid: { type: "string" },
      order: { type: "string" },
    },
    supports: { html: false, anchor: true },
    /** Historical blocks were rendered on the server. */
    save() {
      return null;
    },
    migrate: migrateV2_2_11,
    /**
     * Recognize legacy values in the raw block comment before defaults apply.
     *
     * @param attributes - Attributes present in the saved post content.
     * @returns Whether this comment needs migration.
     */
    isEligible(attributes) {
      return (
        attributes.selectedFormat === "kompakt" ||
        (Array.isArray(attributes.selectedPosts) &&
          attributes.selectedPosts.some(isLegacyPostId))
      );
    },
  },
];

export default deprecated;
