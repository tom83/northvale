<?php

declare(strict_types=1);

namespace Drupal\council_bins\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * The bin collection day lookup: search for a street, see its next dates.
 *
 * The site is static, so the search runs in the browser (js/bin-lookup.js)
 * against the street list at /bin-collection-day/streets.json. Without
 * JavaScript the form stays hidden and the block's message says how else to
 * find out.
 */
#[Block(
  id: 'council_bin_lookup',
  admin_label: new TranslatableMarkup('Bin collection day lookup'),
  category: new TranslatableMarkup('Council tools'),
)]
final class BinLookupBlock extends BlockBase {

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The default configuration.
   */
  public function defaultConfiguration(): array {
    return [
      'no_script_message' => 'The collection day lookup needs JavaScript. You can also phone us to find out your collection day.',
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The block settings form.
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['no_script_message'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Message without JavaScript'),
      '#description' => $this->t('Shown instead of the lookup in browsers without JavaScript. Say how else to find a collection day, such as a phone number.'),
      '#default_value' => $this->configuration['no_script_message'],
      '#rows' => 2,
      '#required' => TRUE,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['no_script_message'] = $form_state->getValue('no_script_message');
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function build(): array {
    return [
      '#theme' => 'council_bin_lookup',
      '#no_script_message' => $this->configuration['no_script_message'],
      '#streets_url' => Url::fromRoute('council_bins.streets')->toString(),
      '#attached' => ['library' => ['council_bins/bin_lookup']],
      '#cache' => ['tags' => ['bin_street_list']],
    ];
  }

}
