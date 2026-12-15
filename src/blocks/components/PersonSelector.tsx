import { __ } from "@wordpress/i18n";
import {
  FormTokenField,
  __experimentalHeading as Heading,
  __experimentalSpacer as Spacer,
  Modal,
  Notice,
  Spinner,
  Button,
  CheckboxControl,
} from "@wordpress/components";
import { useMemo, useState } from "@wordpress/element";
import type { EditProps } from "../faudir/types";
import { usePeople } from "../faudir/directory";

export interface PersonSelectorProps {
  selectedPosts: number[];
  setAttributes: EditProps["setAttributes"];
}

type PostOption = {
  id: number;
  label: string;
};

type PersonToken = string | { value: string };

/**
 * Load the shared directory only while the person picker is open.
 *
 * @param props - Selected WordPress posts and Gutenberg attribute updater.
 * @returns The person token field, list dialog or directory status.
 */
export default function PersonSelector({
  selectedPosts,
  setAttributes,
}: PersonSelectorProps) {
  const { data: posts, isLoading, error, retry } = usePeople();
  const [showModal, setShowModal] = useState(false);

  /**
   * Store both identifiers atomically, retaining posts without FAUdir metadata.
   *
   * @param ids - WordPress IDs in selection order.
   */
  function updateSelection(ids: number[]) {
    const personIds = ids
      .map((id) => posts.find((post) => post.id === id)?.meta?.person_id)
      .filter((id): id is string => typeof id === "string" && id !== "");

    setAttributes({ selectedPosts: ids, selectedPersonIds: personIds });
  }

  const postOptions = useMemo((): PostOption[] => {
    const titleCounts = new Map<string, number>();

    posts.forEach((post) => {
      const title = post?.title?.rendered?.trim() ?? "";
      const currentCount = titleCounts.get(title) ?? 0;
      titleCounts.set(title, currentCount + 1);
    });

    return posts.map((post) => {
      const title = post?.title?.rendered?.trim() ?? "";
      const postLanguage =
        typeof post?.post_language === "string"
          ? post.post_language.trim()
          : "";
      const personId =
        typeof post?.meta?.person_id === "string"
          ? post.meta.person_id.trim()
          : "";

      const isDuplicateTitle = (titleCounts.get(title) ?? 0) > 1;

      let label = title;

      if (isDuplicateTitle) {
        const additions: string[] = [];

        if (postLanguage !== "") {
          additions.push(postLanguage);
        }

        if (personId !== "") {
          additions.push(personId);
        }

        if (additions.length > 0) {
          label = `${title} [${additions.join(" | ")}]`;
        }
      }

      return {
        id: post.id,
        label,
      };
    });
  }, [posts]);

  const suggestionMap = useMemo(() => {
    const map = new Map<string, number>();

    postOptions.forEach((option) => {
      map.set(option.label, option.id);
    });

    return map;
  }, [postOptions]);

  const selectedTitles = useMemo(() => {
    return postOptions
      .filter((option) => {
        return selectedPosts.includes(option.id);
      })
      .map((option) => {
        return option.label;
      });
  }, [postOptions, selectedPosts]);

  const suggestions = useMemo(() => {
    return postOptions.map((option) => {
      return option.label;
    });
  }, [postOptions]);

  if (isLoading) return <Spinner />;
  if (error) {
    return (
      <Notice
        isDismissible={false}
        status="warning"
        actions={[{ label: __("Retry", "rrze-faudir"), onClick: retry }]}
      >
        {__("Could not load contacts.", "rrze-faudir")}
      </Notice>
    );
  }

  return (
    <>
      <Heading level={3}>{__("Select Persons", "rrze-faudir")}</Heading>

      <FormTokenField
        __next40pxDefaultSize
        label={__("Type to add persons", "rrze-faudir")}
        value={selectedTitles}
        suggestions={suggestions}
        disabled={posts.length === 0}
        onChange={(newTokens: PersonToken[]) => {
          const newIds = newTokens
            .map((token) => {
              const tokenValue =
                typeof token === "string" ? token : token.value;
              return suggestionMap.get(tokenValue);
            })
            .filter((id): id is number => {
              return typeof id === "number";
            });

          updateSelection([
            ...selectedPosts.filter((id) => newIds.includes(id)),
            ...newIds.filter((id) => !selectedPosts.includes(id)),
          ]);
        }}
      />

      <Spacer paddingTop="0.5rem" paddingBottom="1rem">
        <Button
          variant="tertiary"
          onClick={() => {
            setShowModal(true);
          }}
          disabled={posts.length === 0}
        >
          {__("Or choose by list.", "rrze-faudir")}
        </Button>
      </Spacer>

      {posts.length === 0 && (
        <Notice isDismissible={false} status="info">
          {__(
            "There are currently no contacts available. Start adding your first FAUdir contacts via the WordPress Dashboard > Persons.",
            "rrze-faudir",
          )}
        </Notice>
      )}

      {showModal && (
        <Modal
          title={__("Select Persons", "rrze-faudir")}
          onRequestClose={() => {
            setShowModal(false);
          }}
        >
          <p>
            {__(
              "Alternatively, select persons from the checkboxes below:",
              "rrze-faudir",
            )}
          </p>

          {postOptions.map((option) => {
            const checked = selectedPosts.includes(option.id);

            return (
              <CheckboxControl
                key={option.id}
                label={option.label}
                checked={checked}
                onChange={() => {
                  updateSelection(
                    checked
                      ? selectedPosts.filter((id) => id !== option.id)
                      : [...selectedPosts, option.id],
                  );
                }}
              />
            );
          })}

          <div style={{ marginTop: "1em" }}>
            <Button
              variant="secondary"
              onClick={() => {
                setShowModal(false);
              }}
            >
              {__("Close", "rrze-faudir")}
            </Button>
          </div>
        </Modal>
      )}
    </>
  );
}
