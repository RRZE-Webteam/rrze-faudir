import {
  useBlockProps,
  InspectorControls,
  BlockControls,
} from "@wordpress/block-editor";
import {
  PanelBody,
  ToolbarGroup,
  ToolbarItem,
  ToolbarButton,
  SVG,
  Path,
  Modal,
  Notice,
  Button,
  Placeholder,
} from "@wordpress/components";
import { useEffect, useMemo, useState, useCallback } from "@wordpress/element";
import apiFetch from "@wordpress/api-fetch";
import { __ } from "@wordpress/i18n";

import {
  EditProps,
  OrganizationResponseProps,
  OfficeHour,
  OrgDataShort,
} from "./types";
import OrganizationIdentifierDetector from "../components/OrganizationIdentifierDetector";
import ImageSelector from "../components/ImageSelector";
import ServiceDataView, { ServiceDataRow } from "../components/ServiceDataView";

import "./editor.scss";

type ContactData = {
  phone: string;
  mail: string;
  url: string;
  street: string;
  zip: string;
  city: string;
};

const WEEKDAY_LABELS: Record<number, string> = {
  0: __("Sunday", "rrze-faudir"),
  1: __("Monday", "rrze-faudir"),
  2: __("Tuesday", "rrze-faudir"),
  3: __("Wednesday", "rrze-faudir"),
  4: __("Thursday", "rrze-faudir"),
  5: __("Friday", "rrze-faudir"),
  6: __("Saturday", "rrze-faudir"),
  7: __("Sunday", "rrze-faudir"),
};

const EMPTY_CONTACT: ContactData = {
  phone: "",
  mail: "",
  url: "",
  street: "",
  zip: "",
  city: "",
};

const DEFAULT_VISIBLE_FIELDS = [
  "name",
  "street",
  "zip",
  "city",
  "phone",
  "mail",
  "url",
  "officeHours",
  "text",
];

/**
 * Format a directory entry for the preview and field visibility dialog.
 *
 * @param entry - Weekday and opening times returned by FAUdir.
 * @returns Separate labels for the card and a single line for the field dialog.
 */
function formatOfficeHour(entry: OfficeHour) {
  const weekdayRaw = entry.weekday;
  const weekdayLabel =
    typeof weekdayRaw === "number"
      ? WEEKDAY_LABELS[weekdayRaw] ?? String(weekdayRaw)
      : weekdayRaw ?? "";

  const from = entry.from ?? "";
  const to = entry.to ?? "";

  const timeLabel = from && to ? `${from} – ${to}` : from || to || "";

  return {
    weekday: weekdayLabel,
    time: timeLabel,
    label: [weekdayLabel, timeLabel].filter(Boolean).join(": "),
  };
}

/**
 * Preview the selected service using the same section structure as the frontend.
 *
 * @param props - Block settings, attribute updater and unique editor instance ID.
 * @returns The setup prompt or the service card with its editing controls.
 */
export default function Edit({
  attributes,
  setAttributes,
  clientId,
}: EditProps) {
  const blockProps = useBlockProps();
  const serviceId = `service-${clientId}`;

  const {
    orgid = "",
    visibleFields: visibleFieldsAttr,
    imageId,
    imageURL = "",
    imageWidth = 0,
    imageHeight = 0,
  } = attributes;

  const visibleFields =
    Array.isArray(visibleFieldsAttr) && visibleFieldsAttr.length > 0
      ? visibleFieldsAttr
      : DEFAULT_VISIBLE_FIELDS;

  const [modalDataView, setModalDataView] = useState(false);
  const [organizationName, setOrganizationName] = useState<string>("");
  const [contact, setContact] = useState<ContactData>({ ...EMPTY_CONTACT });
  const [officeHours, setOfficeHours] = useState<OfficeHour[]>([]);
  const [textContent, setTextContent] = useState<OrgDataShort[]>([]);

  const resetOrgData = useCallback(() => {
    setOrganizationName("");
    setContact({ ...EMPTY_CONTACT });
    setOfficeHours([]);
    setTextContent([]);
  }, []);

  useEffect(() => {
    if (!Array.isArray(visibleFieldsAttr) || visibleFieldsAttr.length === 0) {
      setAttributes({ visibleFields: DEFAULT_VISIBLE_FIELDS });
    }
  }, [visibleFieldsAttr, setAttributes]);

  useEffect(() => {
    resetOrgData();

    if (!orgid) {
      return;
    }

    const controller = new AbortController();

    apiFetch<OrganizationResponseProps>({
      path: `/rrze-faudir/v1/organization?orgid=${encodeURIComponent(orgid)}`,
      signal: controller.signal,
    })
      .then((response: OrganizationResponseProps) => {
        const address = response?.data?.address ?? {};
        const nextContact: ContactData = {
          phone: typeof address?.phone === "string" ? address.phone : "",
          mail: typeof address?.mail === "string" ? address.mail : "",
          url: typeof address?.url === "string" ? address.url : "",
          street: typeof address?.street === "string" ? address.street : "",
          zip: typeof address?.zip === "string" ? address.zip : "",
          city: typeof address?.city === "string" ? address.city : "",
        };

        const resolvedName =
          typeof response?.data?.name === "string" ? response.data.name : "";

        const nextOfficeHours: OfficeHour[] = Array.isArray(
          response?.data?.officeHours,
        )
          ? response.data.officeHours.map((entry) => {
              return {
                weekday: entry?.weekday ?? "",
                from: entry?.from ?? "",
                to: entry?.to ?? "",
              };
            })
          : [];

        const content = Array.isArray(response?.data?.content)
          ? response.data.content
          : [];

        const nextTextContent = content.filter((entry) => {
          return entry?.type === "text";
        });

        setContact(nextContact);
        setOrganizationName(resolvedName);
        setOfficeHours(nextOfficeHours);
        setTextContent(nextTextContent);
      })
      .catch((error) => {
        if (error?.name !== "AbortError") {
          console.error("FAUdir organization request failed", error);
          resetOrgData();
        }
      });

    return () => {
      controller.abort();
    };
  }, [orgid, resetOrgData]);

  const { phone, mail, url, street, zip, city } = contact;

  const formattedOfficeHours = useMemo(() => {
    return officeHours.map(formatOfficeHour).filter(({ label }) => label);
  }, [officeHours]);

  const paragraphs = useMemo(() => {
    return textContent.map((entry) => entry?.text?.de?.trim()).filter(Boolean);
  }, [textContent]);
  const description = paragraphs.join(" ");

  const dataViewDataBuffer = useMemo<ServiceDataRow[]>(() => {
    const rows: ServiceDataRow[] = [
      {
        id: "name",
        label: __("Name", "rrze-faudir"),
        value: organizationName || "",
      },
      {
        id: "street",
        label: __("Street", "rrze-faudir"),
        value: street || "",
      },
      {
        id: "zip",
        label: __("ZIP", "rrze-faudir"),
        value: zip || "",
      },
      {
        id: "city",
        label: __("City", "rrze-faudir"),
        value: city || "",
      },
      {
        id: "phone",
        label: __("Phone", "rrze-faudir"),
        value: phone || "",
      },
      {
        id: "mail",
        label: __("Email", "rrze-faudir"),
        value: mail || "",
      },
      {
        id: "url",
        label: __("Website", "rrze-faudir"),
        value: url || "",
      },
      {
        id: "officeHours",
        label: __("Office hours", "rrze-faudir"),
        value: formattedOfficeHours.map(({ label }) => label).join("\n"),
      },
    ];

    if (description !== "") {
      rows.push({
        id: "text",
        label: __("Text", "rrze-faudir"),
        value: description,
      });
    }

    return rows;
  }, [
    organizationName,
    street,
    zip,
    city,
    phone,
    mail,
    url,
    formattedOfficeHours,
    description,
  ]);

  const toggleFieldVisibility = useCallback(
    (fieldId: string) => {
      const updated = visibleFields.includes(fieldId)
        ? visibleFields.filter((id) => {
            return id !== fieldId;
          })
        : [...visibleFields, fieldId];

      setAttributes({ visibleFields: updated });
    },
    [visibleFields, setAttributes],
  );

  const isFieldVisible = useCallback(
    (fieldId: string): boolean => {
      return visibleFields.includes(fieldId);
    },
    [visibleFields],
  );

  const hasAnyContact = ["phone", "mail", "url"].some((fieldId) => {
    return (
      isFieldVisible(fieldId) && Boolean(contact[fieldId as keyof ContactData])
    );
  });

  const hasAddress = ["street", "zip", "city"].some((fieldId) => {
    return (
      isFieldVisible(fieldId) && Boolean(contact[fieldId as keyof ContactData])
    );
  });

  const showOfficeHours = isFieldVisible("officeHours");
  const hasTitle = isFieldVisible("name") && Boolean(organizationName);

  const dataIcon = (
    <SVG
      xmlns="http://www.w3.org/2000/svg"
      height="24px"
      viewBox="0 -960 960 960"
      width="24px"
      fill="evenodd"
    >
      <Path d="M440-240q116 0 198-81.5T720-520q0-116-82-198t-198-82q-117 0-198.5 82T160-520q0 117 81.5 198.5T440-240Zm0-280Zm0 160q-83 0-147.5-44.5T200-520q28-70 92.5-115T440-680q82 0 146.5 45T680-520q-29 71-93.5 115.5T440-360Zm0-60q55 0 101-26.5t72-73.5q-26-46-72-73t-101-27q-56 0-102 27t-72 73q26 47 72 73.5T440-420Zm0-40q25 0 42.5-17t17.5-43q0-25-17.5-42.5T440-580q-26 0-43 17.5T380-520q0 26 17 43t43 17Zm0 300q-75 0-140.5-28.5t-114-77q-48.5-48.5-77-114T80-520q0-74 28.5-139.5t77-114.5q48.5-49 114-77.5T440-880q74 0 139.5 28.5T694-774q49 49 77.5 114.5T800-520q0 64-21 121t-58 104l159 159-57 56-159-158q-47 37-104 57.5T440-160Z" />
    </SVG>
  );

  if (!orgid) {
    return (
      <div {...blockProps}>
        <Placeholder
          label={__("FAUdir Service-Block", "rrze-faudir")}
          icon={
            <SVG
              xmlns="http://www.w3.org/2000/svg"
              height="24px"
              viewBox="0 -960 960 960"
              width="24px"
              fill="evenodd"
            >
              <Path d="M440-120v-80h320v-284q0-117-81.5-198.5T480-764q-117 0-198.5 81.5T200-484v244h-40q-33 0-56.5-23.5T80-320v-80q0-21 10.5-39.5T120-469l3-53q8-68 39.5-126t79-101q47.5-43 109-67T480-840q68 0 129 24t109 66.5Q766-707 797-649t40 126l3 52q19 9 29.5 27t10.5 38v92q0 20-10.5 38T840-249v49q0 33-23.5 56.5T760-120H440Zm-80-280q-17 0-28.5-11.5T320-440q0-17 11.5-28.5T360-480q17 0 28.5 11.5T400-440q0 17-11.5 28.5T360-400Zm240 0q-17 0-28.5-11.5T560-440q0-17 11.5-28.5T600-480q17 0 28.5 11.5T640-440q0 17-11.5 28.5T600-400Zm-359-62q-7-106 64-182t177-76q89 0 156.5 56.5T720-519q-91-1-167.5-49T435-698q-16 80-67.5 142.5T241-462Z" />
            </SVG>
          }
          instructions={__(
            "Insert your FAUdir Folder/Org Id to display service information.",
            "rrze-faudir",
          )}
        >
          <OrganizationIdentifierDetector
            attributes={attributes}
            setAttributes={setAttributes}
          />
        </Placeholder>
      </div>
    );
  }

  return (
    <div {...blockProps}>
      <BlockControls>
        <ImageSelector
          mediaId={imageId}
          mediaURL={imageURL}
          mediaWidth={imageWidth}
          mediaHeight={imageHeight}
          setAttributes={setAttributes}
        />
        <ToolbarGroup>
          <ToolbarItem>
            {() => {
              return (
                <ToolbarButton
                  label={__("Manage Data Visibility", "rrze-faudir")}
                  icon={dataIcon}
                  onClick={() => {
                    setModalDataView(true);
                  }}
                />
              );
            }}
          </ToolbarItem>
        </ToolbarGroup>
      </BlockControls>

      {modalDataView && (
        <Modal
          size="large"
          onRequestClose={() => {
            setModalDataView(false);
          }}
        >
          <Notice
            isDismissible={false}
            spokenMessage={__(
              "Please be aware, that all data displayed within the service block is in sync with the Portal FAUdir. You cannot change contact details from within your web page.",
              "rrze-faudir",
            )}
            status="info"
          >
            {__(
              "The data displayed below is in sync with FAUdir and cannot be changed from within your website. Contact data can only be edited within the FAUdir Portal.",
              "rrze-faudir",
            )}
          </Notice>

          <ServiceDataView
            data={dataViewDataBuffer}
            visibleFields={visibleFields}
            onToggleField={toggleFieldVisibility}
            search={false}
          />
        </Modal>
      )}

      <InspectorControls>
        <PanelBody title={__("Organization", "rrze-faudir")} initialOpen={true}>
          <OrganizationIdentifierDetector
            attributes={attributes}
            setAttributes={setAttributes}
          />
        </PanelBody>

        <PanelBody
          title={__("Available data", "rrze-faudir")}
          initialOpen={false}
        >
          <Button
            variant="tertiary"
            onClick={() => {
              setModalDataView(true);
            }}
            disabled={modalDataView}
          >
            {__("Manage Data View", "rrze-faudir")}
          </Button>
        </PanelBody>
      </InspectorControls>

      <article
        className={`faudir__service rrze-elements-blocks_service_card${
          imageURL ? "" : " no_image"
        }`}
        aria-labelledby={hasTitle ? `${serviceId}-title` : undefined}
      >
        {attributes.imageURL && (
          <figure className="rrze-elements-blocks_service__figure">
            <img
              className="rrze-elements-blocks_service__image"
              src={imageURL}
              width={imageWidth}
              height={imageHeight}
              alt=""
            />
          </figure>
        )}

        <div className="rrze-elements-blocks_service__information_card">
          {hasTitle && (
            <header className="rrze-elements-blocks_service__meta_headline">
              <h2 id={`${serviceId}-title`} className="meta-headline">
                {organizationName}
              </h2>
              {isFieldVisible("text") &&
                description &&
                (imageURL ? paragraphs : [description]).map(
                  (paragraph, index) => <p key={index}>{paragraph}</p>,
                )}
            </header>
          )}

          {hasAddress && (
            <section
              className="rrze-elements-blocks_service__information"
              aria-labelledby={`${serviceId}-address`}
            >
              <h3 id={`${serviceId}-address`} className="addr-h">
                {__("Address", "rrze-faudir")}
              </h3>
              <address>
                {street && isFieldVisible("street") && (
                  <span>
                    {street}
                    <br />
                  </span>
                )}
                {(zip || city) && (
                  <span>
                    {[
                      isFieldVisible("zip") ? zip : null,
                      isFieldVisible("city") ? city : null,
                    ]
                      .filter(Boolean)
                      .join(" ")}
                  </span>
                )}
              </address>
            </section>
          )}

          {showOfficeHours && formattedOfficeHours.length > 0 && (
            <section
              className="hours-section"
              aria-labelledby={`${serviceId}-hours`}
            >
              <h3 id={`${serviceId}-hours`} className="hours-h">
                {__("Office hours", "rrze-faudir")}
              </h3>
              <ul className="hour-list">
                {formattedOfficeHours.map(({ weekday, time, label }, index) => (
                  <li
                    key={index}
                    className={imageURL ? "hoursAvailable" : undefined}
                  >
                    {imageURL && weekday && time ? (
                      <>
                        <span className="weekday">{weekday}: </span>
                        <span className="daytime">{time}</span>
                      </>
                    ) : (
                      label
                    )}
                  </li>
                ))}
              </ul>
            </section>
          )}

          {hasAnyContact && (
            <section
              className="contact-section"
              aria-labelledby={`${serviceId}-contact`}
            >
              <h3 id={`${serviceId}-contact`} className="contact-h">
                {__("Contact", "rrze-faudir")}
              </h3>
              <ul className="contact-address icon icon-list list-icons">
                {phone && isFieldVisible("phone") && (
                  <li>
                    <a href={`tel:${phone.replace(/\s+/g, "")}`}>{phone}</a>
                  </li>
                )}

                {mail && isFieldVisible("mail") && (
                  <li>
                    <a href={`mailto:${mail}`}>{mail}</a>
                  </li>
                )}

                {url && isFieldVisible("url") && (
                  <li>
                    <a href={url}>{url}</a>
                  </li>
                )}
              </ul>
            </section>
          )}
        </div>
      </article>
    </div>
  );
}
