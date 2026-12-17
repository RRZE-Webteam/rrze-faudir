import { useEffect } from "@wordpress/element";
import { CheckboxControl, SelectControl } from "@wordpress/components";
import { __ } from "@wordpress/i18n";
import { compatibleFields, useEditorSettings } from "../faudir/settings";
import type { EditProps } from "../faudir/types";

interface ShowHideSelectorProps {
  attributes: EditProps["attributes"];
  setAttributes: EditProps["setAttributes"];
  setHasFormatDisplayName: (hasDisplayName: boolean) => void;
}

/**
 * Share field selection and theme-supported card options between setup and the inspector.
 *
 * @param props - Block attributes, their updater and the name-format availability callback.
 * @returns The controls supported by the selected format and active theme.
 */
export default function ShowHideSelector({
  attributes,
  setAttributes,
  setHasFormatDisplayName,
}: ShowHideSelectorProps) {
  const {
    selectedFormat = "default",
    selectedFields = [],
    display = "person",
  } = attributes;

  const settings = useEditorSettings();
  const format = selectedFormat.replace(/^org-/, "") || "default";
  const key = display === "org" ? `org-${format}` : format;
  const availableFields = settings?.avaible_fields_byformat?.[key];
  const translatableFields =
    display === "org"
      ? settings?.available_fields_org
      : settings?.available_fields;
  const shownFields = compatibleFields(selectedFields, availableFields);

  useEffect(() => {
    if (settings) {
      setHasFormatDisplayName(
        availableFields?.includes("format_displayname") ?? false,
      );
    }
  }, [settings, availableFields, setHasFormatDisplayName]);

  useEffect(() => {
    if (shownFields !== selectedFields) {
      setAttributes({ selectedFields: shownFields });
    }
  }, [selectedFields, shownFields, setAttributes]);

  /**
   * Update the selected fields directly, keeping the block as the source of truth.
   *
   * @param field - Key of the checkbox that changed.
   */
  const handleToggleField = (field: string) => {
    setAttributes({
      selectedFields: shownFields.includes(field)
        ? shownFields.filter((item) => item !== field)
        : [...shownFields, field],
    });
  };

  const fieldsToDisplay = (availableFields ?? []).filter(
    (f) => f !== "format_displayname",
  );

  return (
    <div>
      {settings?.supports_card_layout &&
        display === "person" &&
        selectedFormat === "card" && (
          <>
            <SelectControl
              label={__("Card layout", "rrze-faudir")}
              value={attributes.cardLayout}
              options={[
                { label: __("Grid", "rrze-faudir"), value: "grid" },
                { label: __("Horizontal", "rrze-faudir"), value: "horizontal" },
              ]}
              onChange={(cardLayout) => setAttributes({ cardLayout })}
            />
            {attributes.cardLayout === "grid" && (
              <SelectControl
                label={__("Card alignment", "rrze-faudir")}
                value={attributes.cardAlignment}
                options={[
                  { label: __("Centered", "rrze-faudir"), value: "center" },
                  { label: __("Left-aligned", "rrze-faudir"), value: "left" },
                ]}
                onChange={(cardAlignment) => setAttributes({ cardAlignment })}
              />
            )}
            {settings.is_fau_elemental && (
              <CheckboxControl
                label={__("Round profile image", "rrze-faudir")}
                checked={attributes.roundImage}
                disabled={!shownFields.includes("image")}
                onChange={(roundImage) => setAttributes({ roundImage })}
              />
            )}
          </>
        )}
      <h4>{__("Select fields", "rrze-faudir")}</h4>

      {fieldsToDisplay.map((field) => (
        <CheckboxControl
          key={field}
          label={translatableFields?.[field] || field}
          checked={shownFields.includes(field)}
          onChange={() => handleToggleField(field)}
        />
      ))}
    </div>
  );
}
