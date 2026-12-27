<?php

declare(strict_types=1);

namespace Drupal\leap_lego_sibling_nav;

use Drupal\node\NodeInterface;

/**
 * Shared parent visibility rules for Sibling Navigation.
 */
final class SiblingNavHelper {

  /**
   * Checks whether a parent node is published and not archived.
   */
  public static function isParentPublished(NodeInterface $node): bool {
    if (!$node->isPublished()) {
      return FALSE;
    }

    if ($node->hasField('moderation_state') && !$node->get('moderation_state')->isEmpty()) {
      return $node->get('moderation_state')->getString() !== 'archived';
    }

    return TRUE;
  }

}
