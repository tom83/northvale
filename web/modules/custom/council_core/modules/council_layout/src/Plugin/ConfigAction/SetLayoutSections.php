<?php

declare(strict_types=1);

namespace Drupal\council_layout\Plugin\ConfigAction;

use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Config\Action\Attribute\ConfigAction;
use Drupal\Core\Config\Action\ConfigActionException;
use Drupal\Core\Config\Action\ConfigActionPluginInterface;
use Drupal\Core\Config\ConfigManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\layout_builder\SectionListInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Replaces a layout's sections, such as a display's default layout.
 *
 * Core can add components to a section (addComponentToLayout), but not
 * replace the default section Layout Builder creates when it's enabled. And
 * setThirdPartySetting can't set sections: Layout Builder stores them as
 * Section objects. Components get UUIDs, so recipes don't have to make them
 * up. For example:
 *
 * @code
 * core.entity_view_display.node.landing_page.default:
 *   enableLayoutBuilder: {}
 *   setLayoutSections:
 *     -
 *       layout_id: council_one_column
 *       components:
 *         -
 *           region: content
 *           configuration:
 *             id: 'field_block:node:landing_page:field_summary'
 *             label_display: '0'
 *             context_mapping:
 *               entity: layout_builder.entity
 *             formatter:
 *               type: basic_string
 *               label: hidden
 * @endcode
 */
#[ConfigAction(
  id: 'council_layout:setLayoutSections',
  admin_label: new TranslatableMarkup('Set layout sections'),
)]
final class SetLayoutSections implements ConfigActionPluginInterface, ContainerFactoryPluginInterface {

  public function __construct(
    private readonly ConfigManagerInterface $configManager,
    private readonly UuidInterface $uuid,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $container->get(ConfigManagerInterface::class),
      $container->get(UuidInterface::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function apply(string $configName, mixed $value): void {
    if (!is_array($value) || !array_is_list($value)) {
      throw new ConfigActionException('setLayoutSections needs a list of sections.');
    }
    $entity = $this->configManager->loadConfigEntityByName($configName);
    if (!$entity instanceof SectionListInterface) {
      throw new ConfigActionException("$configName doesn't have a layout.");
    }
    $entity->removeAllSections();
    foreach ($value as $section) {
      if (empty($section['layout_id'])) {
        throw new ConfigActionException('Each section needs a layout_id.');
      }
      $components = [];
      foreach ($section['components'] ?? [] as $weight => $component) {
        if (empty($component['region']) || empty($component['configuration']['id'])) {
          throw new ConfigActionException('Each component needs a region and a configuration with an id.');
        }
        $components[] = new SectionComponent(
          $component['uuid'] ?? $this->uuid->generate(),
          $component['region'],
          $component['configuration'],
          ($component['additional'] ?? []) + ['weight' => $component['weight'] ?? $weight],
        );
      }
      $entity->appendSection(new Section($section['layout_id'], $section['layout_settings'] ?? [], $components));
    }
    $entity->save();
  }

}
