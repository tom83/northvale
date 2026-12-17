<?php

declare(strict_types=1);

namespace Drupal\Tests\council_forms\Kernel;

use Drupal\council_forms\StaticForms;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\webform\Entity\Webform;
use Drupal\webform\Entity\WebformSubmission;
use Drupal\webform\WebformInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests publishing webforms on the static site.
 */
#[Group('council_forms')]
#[RunTestsInSeparateProcesses]
final class StaticFormsTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'path',
    'path_alias',
    'webform',
    'council_forms',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('webform_submission');
    $this->installSchema('webform', ['webform']);
    $this->installConfig(['system', 'user', 'webform']);
    $this->setUpCurrentUser([], ['access content', 'access webform overview']);
  }

  /**
   * Creates a webform with one field of each kind the endpoint checks.
   */
  private function createWebform(bool $static): WebformInterface {
    $webform = Webform::create([
      'id' => 'report_a_pothole',
      'title' => 'Report a pothole',
      'status' => WebformInterface::STATUS_OPEN,
      'elements' => <<<'YAML'
        intro:
          '#type': processed_text
          '#text': '<p>Hello</p>'
        details:
          '#type': details
          '#title': Details
          location:
            '#type': textfield
            '#title': 'Street or place name'
            '#required': true
            '#required_error': 'Enter the street or place name'
            '#maxlength': 100
        size:
          '#type': radios
          '#title': 'How big is the pothole?'
          '#options':
            small: Small
            not_sure: 'Not sure'
          '#required': true
        email:
          '#type': email
          '#title': 'Email address (optional)'
        agree:
          '#type': checkbox
          '#title': 'I agree'
        YAML,
    ]);
    $webform->setThirdPartySetting('council_forms', 'static', $static);
    $webform->save();
    return $webform;
  }

  /**
   * The fields the endpoint checks, with the ids its error messages use.
   */
  public function testDescribe(): void {
    $webform = $this->createWebform(TRUE);
    $form = $this->container->get(StaticForms::class)->describe($webform);

    $this->assertSame('/form/report-a-pothole/', $form['page']);
    $this->assertSame('/form/report-a-pothole/confirmation/', $form['confirmation']);
    $this->assertSame(['location', 'size', 'email'], array_column($form['fields'], 'name'), 'Fields in order, nested ones too; markup and checkboxes left out.');

    [$location, $size, $email] = $form['fields'];
    $this->assertTrue($location['required']);
    $this->assertSame('Enter the street or place name', $location['requiredError']);
    $this->assertSame(100, $location['maxlength']);
    $this->assertSame('edit-location', $location['id']);
    $this->assertSame('edit-location', $location['errorBefore']);
    $this->assertSame(['small', 'not_sure'], $size['options']);
    $this->assertSame('edit-size-small', $size['id'], 'The error summary links to the first radio.');
    $this->assertSame('edit-size', $size['errorBefore']);
    $this->assertFalse($email['required']);
    $this->assertSame('email', $email['type']);
  }

  /**
   * A published form posts to the endpoint, with its fields marked.
   */
  public function testFormPostsToEndpoint(): void {
    $webform = $this->createWebform(TRUE);
    $form = $this->buildForm($webform);
    $this->assertSame('/api/forms/report_a_pothole', $form['#action']);
    $this->assertSame('report_a_pothole', $form['#attributes']['data-council-form']);
    $this->assertSame('location', $form['elements']['details']['location']['#wrapper_attributes']['data-council-field']);
    $this->assertSame('size', $form['elements']['size']['#wrapper_attributes']['data-council-field']);
    $this->assertArrayNotHasKey('#wrapper_attributes', $form['elements']['agree'], 'Fields the endpoint does not check are not marked.');
  }

  /**
   * A form that isn't published is left alone and has no field list.
   */
  public function testUnpublishedForm(): void {
    $webform = $this->createWebform(FALSE);
    $this->assertFalse($this->container->get(StaticForms::class)->isStatic($webform));
    $form = $this->buildForm($webform);
    $this->assertArrayNotHasKey('data-council-form', $form['#attributes'] ?? []);

    $response = $this->container->get('http_kernel')->handle(Request::create('/forms/report_a_pothole/fields.json'));
    $this->assertSame(404, $response->getStatusCode());
  }

  /**
   * The field list is published as JSON, and a closed form is not.
   */
  public function testFieldsJson(): void {
    $webform = $this->createWebform(TRUE);
    $response = $this->container->get('http_kernel')->handle(Request::create('/forms/report_a_pothole/fields.json'));
    $this->assertSame(200, $response->getStatusCode());
    $json = json_decode((string) $response->getContent(), TRUE);
    $this->assertSame('report_a_pothole', $json['id']);
    $this->assertCount(3, $json['fields']);

    $webform->setStatus(WebformInterface::STATUS_CLOSED)->save();
    $this->assertFalse($this->container->get(StaticForms::class)->isStatic($webform), 'A closed form is not published.');
  }

  /**
   * Builds a webform's add form, as its page does.
   *
   * @return array<string, mixed>
   *   The form.
   */
  private function buildForm(WebformInterface $webform): array {
    $submission = WebformSubmission::create(['webform_id' => $webform->id()]);
    return $this->container->get('entity.form_builder')->getForm($submission, 'add');
  }

}
