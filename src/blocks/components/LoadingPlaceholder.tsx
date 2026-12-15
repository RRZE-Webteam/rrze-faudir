import type { ReactNode } from "react";
import {
  Placeholder,
  ProgressBar,
  __experimentalSpacer as Spacer,
} from "@wordpress/components";
import { __ } from "@wordpress/i18n";

/**
 * Keep the previous HTML supplied by WordPress visible during refreshes.
 *
 * @param props - The last successful preview, if available.
 * @returns An unobtrusive update notice or the initial progress indicator.
 */
export default function LoadingPlaceholder({
  children,
}: {
  children?: ReactNode;
}) {
  if (children) {
    return (
      <div className="rrze-faudir-preview-refresh">
        <div aria-busy="true">{children}</div>
        <span role="status">{__("Updating…", "rrze-faudir")}</span>
      </div>
    );
  }

  return (
    <Placeholder label={__("FAUdir Preview…", "rrze-faudir")}>
      <Spacer paddingTop="1rem" paddingBottom="1rem">
        <ProgressBar />
      </Spacer>

      <p>{__("The preview is loading…", "rrze-faudir")}</p>
    </Placeholder>
  );
}
