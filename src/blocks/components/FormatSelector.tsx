import { __ } from "@wordpress/i18n";
import { SelectControl } from "@wordpress/components";
import { useCallback, useEffect } from "@wordpress/element";
import { compatibleFields, useEditorSettings } from "../faudir/settings";
import type { EditProps } from "../faudir/types";

interface FormatSelectorProps {
  attributes: EditProps["attributes"];
  setAttributes: EditProps["setAttributes"];
}

/**
 * Offer the current display's formats and commit a format and its fields together.
 *
 * @param props - Block attributes and their updater.
 * @returns The format selector for a person or organization.
 */
export default function FormatSelector({
  attributes,
  setAttributes,
}: FormatSelectorProps) {
  const {
    selectedFormat,
    selectedFields = [],
    display = "person",
  } = attributes;
  const settings = useEditorSettings();
  const byFormat = settings?.avaible_fields_byformat;
  const names = settings?.format_names;
  const isOrg = display === "org";
  const options = Object.keys(byFormat ?? {})
    .filter((key) => key.startsWith("org-") === isOrg)
    .map((key) => {
      const value = key.replace(/^org-/, "");
      return { value, label: names?.[key] || names?.[value] || value };
    });

  const normalizedFormat =
    options.find(({ value }) => value === selectedFormat)?.value ??
    options.find(({ value }) => value === "default")?.value ??
    options[0]?.value;

  /**
   * Commit the target format and remove incompatible fields in one block update.
   *
   * @param format - Selected or fallback format.
   */
  const changeFormat = useCallback(
    (format: string) => {
      if (!format || format === selectedFormat) return;
      const key = isOrg ? `org-${format}` : format;
      const fields = compatibleFields(selectedFields, byFormat?.[key]);
      setAttributes({
        selectedFormat: format,
        ...(fields !== selectedFields && { selectedFields: fields }),
      });
    },
    [byFormat, isOrg, selectedFields, selectedFormat, setAttributes],
  );

  useEffect(() => {
    if (normalizedFormat) changeFormat(normalizedFormat);
  }, [normalizedFormat, changeFormat]);

  return (
    <SelectControl
      label={__("Select Format", "rrze-faudir")}
      value={normalizedFormat ?? ""}
      options={options}
      onChange={changeFormat}
    />
  );
}
