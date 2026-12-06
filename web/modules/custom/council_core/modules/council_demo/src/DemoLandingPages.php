<?php

declare(strict_types=1);

namespace Drupal\council_demo;

use Drupal\Component\Serialization\Yaml;
use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\layout_builder\Field\LayoutSectionItemList;
use Drupal\layout_builder\Plugin\SectionStorage\OverridesSectionStorage;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;

/**
 * Builds the demo landing pages from data/landing_pages.yml.
 *
 * Inline blocks and their paragraphs are made the way the Layout Builder UI
 * makes them: serialized into the component, then saved with the page.
 */
final class DemoLandingPages {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly UuidInterface $uuid,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ModuleExtensionList $moduleList,
  ) {}

  /**
   * Builds the landing pages.
   *
   * @param bool $replace
   *   Delete and rebuild pages that exist already. Otherwise they are left
   *   alone.
   * @param string|null $file
   *   The YAML file. Defaults to the module's data/landing_pages.yml.
   *
   * @return array<string, string>
   *   What happened to each page ("created", "replaced" or "skipped"), by
   *   title.
   *
   * @throws \RuntimeException
   *   If the file refers to content that doesn't exist.
   */
  public function build(bool $replace = FALSE, ?string $file = NULL): array {
    $file ??= $this->moduleList->getPath('council_demo') . '/data/landing_pages.yml';
    $pages = Yaml::decode((string) file_get_contents($file));
    $results = [];
    foreach ($pages as $page) {
      $existing = $this->loadByLabel('node', $page['title'], 'landing_page');
      if ($existing && !$replace) {
        $results[$page['title']] = 'skipped';
        continue;
      }
      // council_tome deletes the page's inline blocks and paragraphs too.
      $existing?->delete();
      $this->buildPage($page);
      $results[$page['title']] = $existing ? 'replaced' : 'created';
    }
    return $results;
  }

  /**
   * Builds one landing page.
   *
   * @param array<string, mixed> $definition
   *   The page, as described in landing_pages.yml.
   */
  private function buildPage(array $definition): void {
    $values = [
      'type' => 'landing_page',
      'title' => $definition['title'],
      'field_summary' => $definition['summary'],
      'moderation_state' => 'published',
      'uid' => 1,
    ];
    if (isset($definition['alias'])) {
      $values['path'] = ['alias' => $definition['alias'], 'pathauto' => 0];
    }
    $page = $this->entityTypeManager->getStorage('node')->create($values);
    // Inline blocks record their usage against the page's ID, so the page
    // needs one before it gets a layout.
    $page->save();

    $layout = $page->get(OverridesSectionStorage::FIELD_NAME);
    assert($layout instanceof LayoutSectionItemList);
    foreach ($definition['sections'] as $section) {
      $components = [];
      foreach ($section['regions'] as $region => $blocks) {
        foreach ($blocks as $block) {
          $components[] = $this->component($region, $block, $definition['title']);
        }
      }
      $layout->appendSection(new Section($section['layout'], ['label' => ''], $components));
    }
    $page->save();

    if (!empty($definition['front_page'])) {
      $path = $definition['alias'] ?? '/node/' . $page->id();
      $this->configFactory->getEditable('system.site')->set('page.front', $path)->save();
    }
  }

  /**
   * Makes a Layout Builder component from a block definition.
   *
   * @param string $region
   *   The layout region.
   * @param array<string, mixed> $block
   *   The block, as described in landing_pages.yml.
   * @param string $page_title
   *   The page's title, for block descriptions.
   */
  private function component(string $region, array $block, string $page_title): SectionComponent {
    $configuration = [
      'label' => $block['label'] ?? '',
      'label_display' => isset($block['label']) ? 'visible' : '0',
    ];
    if (isset($block['type'])) {
      $content = $this->entityTypeManager->getStorage('block_content')->create([
        'type' => $block['type'],
        'info' => sprintf('%s: %s', $page_title, $block['label'] ?? $block['type']),
        'reusable' => FALSE,
      ] + $this->resolve($block['fields'] ?? []));
      $configuration += [
        'id' => 'inline_block:' . $block['type'],
        'provider' => 'layout_builder',
        'view_mode' => 'full',
        'block_serialized' => serialize($content),
      ];
    }
    else {
      $configuration += ['id' => $block['plugin']] + ($block['settings'] ?? []);
      // Views blocks take their heading from the view unless overridden.
      if (str_starts_with($block['plugin'], 'views_block:') && isset($block['label'])) {
        $configuration['views_label'] = $block['label'];
      }
    }
    return new SectionComponent($this->uuid->generate(), $region, $configuration);
  }

  /**
   * Resolves references to demo content in field values.
   *
   * @param array<mixed> $values
   *   Field values, possibly with {node: ...}, {link: ...} and the like.
   *
   * @return array<mixed>
   *   Values ready for an entity.
   */
  private function resolve(array $values): array {
    foreach ($values as $key => $value) {
      if (!is_array($value)) {
        continue;
      }
      $values[$key] = match (TRUE) {
        isset($value['node']) => $this->loadOrFail('node', $value['node']),
        isset($value['media']) => $this->loadOrFail('media', $value['media']),
        isset($value['link']) => $this->link($value['link'], $value['title'] ?? NULL),
        isset($value['html']) => ['value' => $value['html'], 'format' => 'basic_html'],
        isset($value['paragraph']) => $this->entityTypeManager->getStorage('paragraph')->create([
          'type' => $value['paragraph'],
        ] + $this->resolve($value['fields'] ?? [])),
        // A list of values, such as a multi-value field.
        default => $this->resolve($value),
      };
    }
    return $values;
  }

  /**
   * Makes a link field value.
   *
   * @param string $target
   *   A page title, an internal: URI or an https:// URL.
   * @param string|null $title
   *   The link text. Defaults to the page title.
   *
   * @return array{uri: string, title: string}
   *   The link field item.
   */
  private function link(string $target, ?string $title): array {
    if (preg_match('/^(internal:|https:)/', $target)) {
      if ($title === NULL) {
        throw new \RuntimeException(sprintf('The link to "%s" needs a title.', $target));
      }
      return ['uri' => $target, 'title' => $title];
    }
    $node = $this->loadOrFail('node', $target);
    // Tome exports entity: URIs by UUID, so they survive a rebuild.
    return ['uri' => 'entity:node/' . $node->id(), 'title' => $title ?? (string) $node->label()];
  }

  /**
   * Loads an entity by its label, failing if there isn't exactly one.
   */
  private function loadOrFail(string $entity_type, string $label): EntityInterface {
    $entity = $this->loadByLabel($entity_type, $label);
    if ($entity === NULL) {
      throw new \RuntimeException(sprintf('No %s called "%s". Import the demo content first: drush migrate:import --tag=council_demo', $entity_type, $label));
    }
    return $entity;
  }

  /**
   * Loads an entity by its label.
   *
   * @throws \RuntimeException
   *   If more than one entity has the label.
   */
  private function loadByLabel(string $entity_type, string $label, ?string $bundle = NULL): ?EntityInterface {
    $definition = $this->entityTypeManager->getDefinition($entity_type);
    $properties = [(string) $definition->getKey('label') => $label];
    if ($bundle !== NULL) {
      $properties[(string) $definition->getKey('bundle')] = $bundle;
    }
    $entities = $this->entityTypeManager->getStorage($entity_type)->loadByProperties($properties);
    if (count($entities) > 1) {
      throw new \RuntimeException(sprintf('More than one %s is called "%s".', $entity_type, $label));
    }
    return $entities ? reset($entities) : NULL;
  }

}
