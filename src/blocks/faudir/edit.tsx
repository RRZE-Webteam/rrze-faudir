import { __ } from "@wordpress/i18n";
import {
  InspectorControls,
  BlockControls,
  useBlockProps,
} from "@wordpress/block-editor";
import {
  PanelBody,
  __experimentalHeading as Heading,
  ToolbarGroup,
  ToolbarItem,
  ToolbarButton,
  __experimentalToggleGroupControlOption as ToggleGroupControlOption,
  __experimentalToggleGroupControl as ToggleGroupControl,
} from "@wordpress/components";
import { useState, useEffect } from "@wordpress/element";
import { pencil as edit, check, postAuthor, styles } from "@wordpress/icons";

import CustomServerSideRender from "../components/CustomServerSideRender";
import OrganizationNumberDetector from "../components/OrganizationNumberDetector";
import PersonSelector from "../components/PersonSelector";
import CategorySelector from "../components/CategorySelector";
import FormatSelector from "../components/FormatSelector";
import ShowHideSelector from "../components/ShowHideSelector";
import NameFormatSelector from "../components/NameFormatSelector";
import CustomPlaceholder from "../components/CustomPlaceholder";
import OrganizationIdentifierDetector from "../components/OrganizationIdentifierDetector";
import RoleSelector from "../components/RoleSelector";
import SortSelector from "../components/SortSelector";
import PersonIdentifierDetector from "../components/PersonIdentifierDetector";

import type { EditProps } from "./types";
import { getDefaultFields } from "./defaults";
import { compatibleFields, getEditorSettings } from "./settings";

import "../../scss/rrze-faudir.scss";
import "./editor.scss";

/**
 * Resolve missing defaults once per format, before sending a preview request.
 * Clearing the last field deliberately must not restore the defaults.
 *
 * @param attributes - Current block configuration.
 * @param setAttributes - Gutenberg attribute updater.
 * @returns Whether the renderer can use the current field selection.
 */
function useFieldsReady(
  attributes: EditProps["attributes"],
  setAttributes: EditProps["setAttributes"],
): boolean {
  const { display = "person", selectedFormat = "default" } = attributes;
  const key = display === "org" ? `org-${selectedFormat}` : selectedFormat;
  const hasFields = Boolean(attributes.selectedFields?.length);
  const [resolved, setResolved] = useState(hasFields ? key : null);

  useEffect(() => {
    if (resolved === key) return;
    if (hasFields) {
      setResolved(key);
      return;
    }

    let active = true;
    getEditorSettings()
      .then((settings) => {
        if (!active) return;
        const fields = compatibleFields(
          getDefaultFields(settings, display, selectedFormat),
          settings.avaible_fields_byformat?.[key],
        );
        if (fields.length) setAttributes({ selectedFields: fields });
        setResolved(key);
      })
      .catch(() => {
        // Preserve the server's fallback when the settings endpoint is unavailable.
        if (active) setResolved(key);
      });
    return () => {
      active = false;
    };
  }, [display, selectedFormat, key, hasFields, resolved, setAttributes]);

  // Once mounted, the renderer can debounce subsequent format changes in place.
  return hasFields || resolved !== null;
}

/**
 * Keep one preview mounted while switching between setup steps and the canvas.
 *
 * @param props - Gutenberg block selection and editable attributes.
 * @returns The FAUdir toolbar, inspector, setup controls and live preview.
 */
export default function Edit({
  attributes,
  setAttributes,
  isSelected,
}: EditProps) {
  const fieldsReady = useFieldsReady(attributes, setAttributes);
  const isOrg = attributes.display === "org";
  const [isAppearancePanelOpen, setIsAppearancePanelOpen] =
    useState<boolean>(false);
  const [hasFormatDisplayName, setHasFormatDisplayName] =
    useState<boolean>(false);

  const blockProps = useBlockProps();

  const {
    selectedCategory = "",
    selectedPosts = [],
    initialSetup,
  } = attributes;

  /** Toggle configuration without changing which data the preview displays. */
  const handleToolbarConfiguration = () => {
    setAttributes({ initialSetup: !initialSetup });
  };

  /**
   * Update the display type in one step and let Gutenberg handle undo and redo.
   *
   * @param organization - Whether the block should show an organization.
   */
  const setIsOrg = (organization: boolean) => {
    setAttributes({ display: organization ? "org" : "person" });
  };

  return (
    <div {...blockProps}>
      <BlockControls>
        <ToolbarGroup>
          {attributes.initialSetup && (
            <ToolbarItem>
              {() => {
                return (
                  <ToolbarButton
                    icon={!isAppearancePanelOpen ? styles : postAuthor}
                    label={
                      !isAppearancePanelOpen
                        ? __("Change the Appearance", "rrze-faudir")
                        : __("Change the Data", "rrze-faudir")
                    }
                    onClick={() => {
                      setIsAppearancePanelOpen(!isAppearancePanelOpen);
                    }}
                  />
                );
              }}
            </ToolbarItem>
          )}
          <ToolbarItem>
            {() => {
              return (
                <ToolbarButton
                  icon={!attributes.initialSetup ? edit : check}
                  label={
                    !attributes.initialSetup
                      ? __("Configure your contact", "rrze-faudir")
                      : __("Finish configuration", "rrze-faudir")
                  }
                  onClick={handleToolbarConfiguration}
                />
              );
            }}
          </ToolbarItem>
        </ToolbarGroup>
      </BlockControls>

      <InspectorControls>
        <PanelBody
          title={__("Data Selection", "rrze-faudir")}
          initialOpen={!initialSetup}
        >
          <ToggleGroupControl
            __next40pxDefaultSize
            __nextHasNoMarginBottom
            isBlock
            label={__(
              "What type of Contact do you want to display?",
              "rrze-faudir",
            )}
            help={__(
              "Do you want to output a Person entry or a FAUdir Institution/Folder?",
              "rrze-faudir",
            )}
            onChange={(value) => setIsOrg(value === "org")}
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

          {!isOrg ? (
            <>
              <hr />
              <PersonSelector
                selectedPosts={selectedPosts}
                setAttributes={setAttributes}
              />
              <hr />
              <PersonIdentifierDetector
                attributes={attributes}
                setAttributes={setAttributes}
              />
              <hr />
              <CategorySelector
                selectedCategory={selectedCategory}
                setAttributes={setAttributes}
              />
              <hr />
              <RoleSelector
                attributes={attributes}
                setAttributes={setAttributes}
              />
              <hr />
              <OrganizationNumberDetector
                attributes={attributes}
                setAttributes={setAttributes}
              />
              <hr />
              <OrganizationIdentifierDetector
                attributes={attributes}
                setAttributes={setAttributes}
              />
            </>
          ) : (
            <>
              <hr />
              <OrganizationNumberDetector
                attributes={attributes}
                setAttributes={setAttributes}
              />
              <hr />
              <OrganizationIdentifierDetector
                attributes={attributes}
                setAttributes={setAttributes}
              />
            </>
          )}
        </PanelBody>

        <PanelBody title={__("Appearance", "rrze-faudir")} initialOpen={false}>
          <FormatSelector
            attributes={attributes}
            setAttributes={setAttributes}
          />
          <hr />
          <ShowHideSelector
            attributes={attributes}
            setAttributes={setAttributes}
            setHasFormatDisplayName={setHasFormatDisplayName}
          />
          <hr />
          <NameFormatSelector
            attributes={attributes}
            setAttributes={setAttributes}
            hasFormatDisplayName={hasFormatDisplayName}
          />
        </PanelBody>

        {attributes.display !== "org" && (
          <PanelBody title={__("Sorting", "rrze-faudir")} initialOpen={false}>
            <SortSelector
              attributes={attributes}
              setAttributes={setAttributes}
            />
            <hr />
            <RoleSelector
              attributes={attributes}
              setAttributes={setAttributes}
            />
          </PanelBody>
        )}
      </InspectorControls>

      {initialSetup && (
        <CustomPlaceholder
          attributes={attributes}
          setAttributes={setAttributes}
          isOrg={isOrg}
          setIsOrg={setIsOrg}
          isAppearancePanelOpen={isAppearancePanelOpen}
          setIsAppearancePanelOpen={setIsAppearancePanelOpen}
          setHasFormatDisplayName={setHasFormatDisplayName}
          hasFormatDisplayName={hasFormatDisplayName}
        />
      )}
      {initialSetup && (
        <Heading level={2}>{__("Preview", "rrze-faudir")}</Heading>
      )}
      <CustomServerSideRender
        attributes={attributes}
        fieldsReady={fieldsReady}
        isSelected={isSelected}
      />
    </div>
  );
}
