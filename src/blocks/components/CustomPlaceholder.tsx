import { __ } from "@wordpress/i18n";
import {
  Placeholder,
  __experimentalToggleGroupControl as ToggleGroupControl,
  __experimentalToggleGroupControlOption as ToggleGroupControlOption,
  __experimentalSpacer as Spacer,
  __experimentalHeading as Heading,
  Button,
  Panel,
  PanelBody,
} from "@wordpress/components";
import type { EditProps } from "../faudir/types";
import PersonSelector from "./PersonSelector";
import CategorySelector from "./CategorySelector";
import OrganizationNumberDetector from "./OrganizationNumberDetector";
import OrganizationIdentifierDetector from "./OrganizationIdentifierDetector";
import FormatSelector from "./FormatSelector";
import ShowHideSelector from "./ShowHideSelector";
import NameFormatSelector from "./NameFormatSelector";
import PersonIdentifierDetector from "./PersonIdentifierDetector";

interface CustomPlaceholderProps {
  attributes: EditProps["attributes"];
  setAttributes: EditProps["setAttributes"];
  isOrg: boolean;
  setIsOrg: (isOrg: boolean) => void;
  isAppearancePanelOpen: boolean;
  setIsAppearancePanelOpen: (isAppearancePanelOpen: boolean) => void;
  setHasFormatDisplayName: (hasFormatDisplayName: boolean) => void;
  hasFormatDisplayName: boolean;
}

/**
 * Show data or appearance controls above the persistent block preview.
 *
 * @param props - Configuration and navigation for the two setup steps.
 * @returns The active setup panel.
 */
export default function CustomPlaceholder({
  attributes,
  setAttributes,
  isOrg,
  setIsOrg,
  isAppearancePanelOpen,
  setIsAppearancePanelOpen,
  setHasFormatDisplayName,
  hasFormatDisplayName,
}: CustomPlaceholderProps) {
  /** Show the appearance controls without closing setup. */
  const onClickChangeAppearance = () => {
    setIsAppearancePanelOpen(true);
  };

  /** Finish setup, keeping the live preview on the canvas. */
  const onClickInitialSetupConfirm = () => {
    setAttributes({
      initialSetup: false,
    });
  };

  /** Return to the contact selection step. */
  const onClickChangeData = () => {
    setIsAppearancePanelOpen(false);
  };

  return (
    <Placeholder label={__("Setup your FAUdir Block", "rrze-faudir")}>
      {!isAppearancePanelOpen ? (
        <div style={{ minWidth: "100%" }}>
          <Spacer paddingBottom="1.5rem" paddingTop="1rem">
            <Heading level={2}>
              {__(
                "Which type of contact would you like to display?",
                "rrze-faudir",
              )}
            </Heading>
            <ToggleGroupControl
              __next40pxDefaultSize
              __nextHasNoMarginBottom
              isBlock
              label={__("Contact type", "rrze-faudir")}
              help={__(
                "Do you want to output a Person entry or a FAUdir Institution/Folder?",
                "rrze-faudir",
              )}
              onChange={(value) => {
                if (value === "person") {
                  setIsOrg(false);
                } else {
                  setIsOrg(true);
                }
              }}
              value={isOrg ? "org" : "person"}
            >
              <ToggleGroupControlOption
                label={__("Persons", "rrze-faudir")}
                value={"person"}
              />
              <ToggleGroupControlOption
                label={__("Organization or FAUdir-Folder", "rrze-faudir")}
                value={"org"}
              />
            </ToggleGroupControl>
          </Spacer>

          <hr />

          {!isOrg ? (
            <>
              <Spacer paddingTop="1rem">
                <Heading level={2}>
                  {__("Select Contacts to display", "rrze-faudir")}
                </Heading>
              </Spacer>

              <div style={{ minWidth: "100%" }}>
                <Panel>
                  <PanelBody
                    title={__(
                      "Select Contacts from your WordPress Site",
                      "rrze-faudir",
                    )}
                    initialOpen={false}
                  >
                    <Spacer paddingTop="1rem" paddingBottom="1.5rem">
                      <PersonSelector
                        selectedPosts={attributes.selectedPosts}
                        setAttributes={setAttributes}
                      />
                      <CategorySelector
                        selectedCategory={attributes.selectedCategory}
                        setAttributes={setAttributes}
                      />
                    </Spacer>
                  </PanelBody>

                  <PanelBody
                    title={__(
                      "Select Contacts directly from FAUdir",
                      "rrze-faudir",
                    )}
                    initialOpen={false}
                  >
                    <Spacer paddingTop="1rem" paddingBottom="1.5rem">
                      <PersonIdentifierDetector
                        attributes={attributes}
                        setAttributes={setAttributes}
                      />

                      <OrganizationNumberDetector
                        attributes={attributes}
                        setAttributes={setAttributes}
                      />

                      <OrganizationIdentifierDetector
                        attributes={attributes}
                        setAttributes={setAttributes}
                      />
                    </Spacer>
                  </PanelBody>
                </Panel>
              </div>
            </>
          ) : (
            <>
              <Spacer paddingTop="1rem">
                <Heading level={2}>
                  {__(
                    "Select Organization or FAUdir-Folder to display",
                    "rrze-faudir",
                  )}
                </Heading>
              </Spacer>

              <Spacer paddingTop="1.5rem" paddingBottom="1rem">
                <OrganizationNumberDetector
                  attributes={attributes}
                  setAttributes={setAttributes}
                  label={__("Via FAUOrg Number", "rrze-faudir")}
                  helpText={__(
                    "To display an Institution as contact, insert your FAUOrg Number (Cost center number).",
                    "rrze-faudir",
                  )}
                />

                <OrganizationIdentifierDetector
                  attributes={attributes}
                  setAttributes={setAttributes}
                />
              </Spacer>
            </>
          )}

          <Spacer paddingTop="1rem" paddingBottom="1.5rem">
            <Button variant="tertiary" onClick={onClickInitialSetupConfirm}>
              {__("Finish initial setup", "rrze-faudir")}
            </Button>

            <Button variant="primary" onClick={onClickChangeAppearance}>
              {__("Step 2: Change Appearance", "rrze-faudir")}
            </Button>
          </Spacer>
        </div>
      ) : (
        <div>
          <Spacer paddingBottom="1.5rem" paddingTop="1rem">
            <Heading level={2}>
              {__("Configure the appearance of your Contact", "rrze-faudir")}
            </Heading>

            <FormatSelector
              attributes={attributes}
              setAttributes={setAttributes}
            />

            <ShowHideSelector
              attributes={attributes}
              setAttributes={setAttributes}
              setHasFormatDisplayName={setHasFormatDisplayName}
            />

            <NameFormatSelector
              attributes={attributes}
              setAttributes={setAttributes}
              hasFormatDisplayName={hasFormatDisplayName}
            />

            <Spacer paddingTop="1rem" />

            <Button variant="tertiary" onClick={onClickChangeData}>
              {__("Back to Data selection", "rrze-faudir")}
            </Button>

            <Button variant="primary" onClick={onClickInitialSetupConfirm}>
              {__("Finish initial setup", "rrze-faudir")}
            </Button>
          </Spacer>
        </div>
      )}
    </Placeholder>
  );
}
