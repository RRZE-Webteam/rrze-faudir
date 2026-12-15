import { Placeholder } from "@wordpress/components";
import { __ } from "@wordpress/i18n";
import ServerSideRender from "@wordpress/server-side-render";
import { useEffect, useRef, useState } from "@wordpress/element";
import type { EditProps } from "../faudir/types";
import LoadingPlaceholder from "./LoadingPlaceholder";
import EmptyPlaceholder from "./EmptyPlaceholder";

interface CustomServerSideRenderProps {
  attributes: EditProps["attributes"];
  isSelected?: boolean;
  fieldsReady?: boolean;
}

/**
 * Mirror the sources accepted by the shortcode, including the role fallback
 * that uses the site's default organization on the server.
 *
 * @param attributes - Current data selection.
 * @returns Whether a preview request can produce a contact.
 */
function hasSelection(attributes: EditProps["attributes"]): boolean {
  if (attributes.orgid?.trim() || attributes.orgnr?.trim()) return true;
  if (attributes.display === "org") return false;
  return Boolean(
    attributes.identifier?.trim() ||
      attributes.selectedPosts?.length ||
      attributes.selectedPersonIds?.some((id) => String(id ?? "").trim()) ||
      attributes.selectedCategory?.trim() ||
      attributes.role?.trim(),
  );
}

/**
 * Defer offscreen previews once, then keep the same WordPress renderer mounted.
 * Its built-in request lifecycle debounces changes and cancels obsolete fetches.
 *
 * @param props - Block attributes, selection and field initialization state.
 * @returns The deferred placeholder, local instructions or live preview.
 */
export default function CustomServerSideRender({
  attributes,
  isSelected = false,
  fieldsReady = true,
}: CustomServerSideRenderProps) {
  const immediate = isSelected || attributes.initialSetup;
  const [activated, setActivated] = useState(Boolean(immediate));
  const placeholder = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (activated) return;
    const node = placeholder.current;
    // Gutenberg can render the canvas in a separate iframe.
    const Observer = node?.ownerDocument.defaultView?.IntersectionObserver;
    if (immediate || !node || !Observer) {
      setActivated(true);
      return;
    }
    const observer = new Observer(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
          observer.disconnect();
          setActivated(true);
        }
      },
      { root: node.ownerDocument, rootMargin: "600px 0px" },
    );
    observer.observe(node);
    return () => observer.disconnect();
  }, [activated, immediate]);

  if (!activated && !immediate) {
    return (
      <div
        ref={placeholder}
        className="rrze-faudir-preview-deferred"
        aria-hidden="true"
      />
    );
  }

  if (!hasSelection(attributes)) {
    return (
      <Placeholder label={__("FAUdir Preview…", "rrze-faudir")}>
        <p>
          {attributes.display === "org"
            ? __("Select an organization to see a preview.", "rrze-faudir")
            : __(
                "Select a person, a category or an organization to see a preview.",
                "rrze-faudir",
              )}
        </p>
      </Placeholder>
    );
  }
  if (!fieldsReady) return <LoadingPlaceholder />;

  return (
    <ServerSideRender
      block="rrze-faudir/block"
      attributes={{
        role: attributes.role,
        orgnr: attributes.orgnr,
        orgid: attributes.orgid,
        selectedFormat: attributes.selectedFormat,
        cardLayout: attributes.cardLayout,
        cardAlignment: attributes.cardAlignment,
        roundImage: attributes.roundImage,
        selectedFields: attributes.selectedFields,
        selectedCategory: attributes.selectedCategory,
        selectedPosts: attributes.selectedPosts,
        selectedPersonIds: attributes.selectedPersonIds,
        url: attributes.url,
        sort: attributes.sort,
        order: attributes.order,
        format_displayname: attributes.format_displayname,
        display: attributes.display,
        identifier: attributes.identifier,
      }}
      LoadingResponsePlaceholder={LoadingPlaceholder}
      EmptyResponsePlaceholder={EmptyPlaceholder}
    />
  );
}
