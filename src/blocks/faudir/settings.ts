import apiFetch from "@wordpress/api-fetch";
import { useEffect, useState } from "@wordpress/element";
import type { SettingsRESTApi } from "./types";

let editorSettings: Promise<SettingsRESTApi> | undefined;

/**
 * Share the settings request across blocks and controls in this editor document.
 * A failed request must not prevent a later mount from trying again.
 *
 * @returns The pending or fulfilled settings request.
 */
export function getEditorSettings(): Promise<SettingsRESTApi> {
  if (!editorSettings) {
    const request = apiFetch<SettingsRESTApi>({
      path: "/wp/v2/settings/rrze_faudir_options",
    });
    editorSettings = request;
    request.catch(() => {
      if (editorSettings === request) resetEditorSettings();
    });
  }
  return editorSettings;
}

/** Forget the shared request without interrupting existing consumers. */
export function resetEditorSettings(): void {
  editorSettings = undefined;
}

/**
 * Subscribe a control to settings, leaving other subscribers intact on unmount.
 *
 * @returns The editor settings once available.
 */
export function useEditorSettings(): SettingsRESTApi | undefined {
  const [settings, setSettings] = useState<SettingsRESTApi>();

  useEffect(() => {
    let active = true;
    getEditorSettings()
      .then((data) => {
        if (active) setSettings(data);
      })
      .catch((error) => {
        if (active) console.error("Error loading FAUdir settings:", error);
      });

    return () => {
      active = false;
    };
  }, []);

  return settings;
}

/**
 * Keep the field order and reuse the saved array when nothing needs removing.
 * Missing format information must never clear a user's selection.
 *
 * @param selected - Fields selected in the block.
 * @param available - Fields configured for the target format.
 * @returns The compatible selection.
 */
export function compatibleFields(
  selected: string[],
  available?: string[],
): string[] {
  if (!available?.length) return selected;
  const fields = selected.filter((field) => available.includes(field));
  return fields.length === selected.length ? selected : fields;
}
