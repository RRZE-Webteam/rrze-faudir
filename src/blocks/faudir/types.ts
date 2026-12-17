import type { BlockEditProps } from "@wordpress/blocks";

export interface FaudirBlockAttributes extends Record<string, unknown> {
  selectedCategory: string;
  selectedPosts: number[];
  selectedPersonIds: string[];
  selectedFormat: string;
  cardLayout: "grid" | "horizontal";
  cardAlignment: "center" | "left";
  roundImage: boolean;
  selectedFields: string[];
  role: string;
  orgnr: string;
  url: string;
  showCategory: boolean;
  showPosts: boolean;
  sort: string;
  order: string;
  format_displayname: string;
  initialSetup: boolean;
  display: "person" | "org";
  orgid: string;
  identifier: string;
}

export type EditProps = Pick<
  BlockEditProps<FaudirBlockAttributes>,
  "attributes" | "setAttributes" | "isSelected"
>;

export interface WPCategory {
  name: string;
  slug: string;
}

export interface SettingsRESTApi {
  is_fau_elemental: boolean;
  supports_card_layout: boolean;
  show_output_fields_person_default: string[];
  show_output_fields_person_page: string[];
  show_output_fields_org_default: string[];
  available_fields: Record<string, string>;
  available_fields_org: Record<string, string>;
  avaible_fields_byformat: {
    [format: string]: string[];
  };
  default_organization: DefaultOrganization | null;
  format_names: {
    [format: string]: string;
  };
}

export interface DefaultOrganization extends Record<string, unknown> {
  ids?: string[];
  name?: string;
  orgnr?: string;
}

export interface CustomPersonRESTApi {
  id: number;
  title: { rendered: string };
  post_language?: string;
  meta?: { person_id?: string };
}
