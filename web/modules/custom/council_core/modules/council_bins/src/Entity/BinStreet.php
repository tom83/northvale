<?php

declare(strict_types=1);

namespace Drupal\council_bins\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorage;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A street, and when its bins are collected.
 *
 * Every street has one collection day. Weeks alternate between "A" and "B"
 * (see council_bins.settings): recycling goes on the street's week, general
 * waste on the other, and food waste every week. Real councils get this
 * from their waste system; here it is imported from the demo CSV.
 */
#[ContentEntityType(
  id: 'bin_street',
  label: new TranslatableMarkup('Street (bin collections)'),
  label_collection: new TranslatableMarkup('Streets (bin collections)'),
  label_singular: new TranslatableMarkup('street'),
  label_plural: new TranslatableMarkup('streets'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'name',
  ],
  handlers: [
    'storage' => SqlContentEntityStorage::class,
  ],
  base_table: 'bin_street',
  admin_permission: 'administer bin streets',
)]
final class BinStreet extends ContentEntityBase {

  /**
   * {@inheritdoc}
   *
   * @return array<string, \Drupal\Core\Field\FieldDefinitionInterface>
   *   The base fields.
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Street name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 128);
    $fields['locality'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Town or village'))
      ->setDescription(new TranslatableMarkup('Tells apart streets with the same name.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 128);
    $fields['collection_day'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Collection day'))
      ->setDescription(new TranslatableMarkup('1 (Monday) to 5 (Friday).'))
      ->setRequired(TRUE)
      ->addPropertyConstraints('value', ['Range' => ['min' => 1, 'max' => 5]]);
    $fields['recycling_week'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Recycling week'))
      ->setDescription(new TranslatableMarkup('A or B. General waste is collected in the other week.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 1)
      ->addPropertyConstraints('value', ['Choice' => ['choices' => ['A', 'B']]]);
    return $fields;
  }

  /**
   * Gets the data the lookup needs.
   *
   * @return array{name: string, locality: string, day: int, week: string}
   *   The street.
   */
  public function toLookup(): array {
    return [
      'name' => (string) $this->get('name')->value,
      'locality' => (string) $this->get('locality')->value,
      'day' => (int) $this->get('collection_day')->value,
      'week' => (string) $this->get('recycling_week')->value,
    ];
  }

}
