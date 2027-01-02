<?php
/**
 * Test for the core class.
 *
 * @since 1.8.0
 */
class Core_Class_Tests extends WP_UnitTestCase {

	/**
	 * EverestForms instance.
	 *
	 * @var \EverestForms instance
	 */
	protected $evf;

	/**
	 * Setup test.
	 *
	 * @since 1.8
	 */
	public function setUp(): void {
		$this->evf = evf();
	}

	/**
	 * Test EVF has static instance.
	 *
	 * @since 1.8
	 */
	public function test_evf_instance() {
		$this->assertSame( evf(), EverestForms::instance() );
	}

	/**
	 * Test class instance.
	 *
	 * @since 1.8
	 */
	public function test_evf_class_instances() {
		$this->assertInstanceOf( 'EverestForms', $this->evf );
		$this->assertNull( $this->evf->integrations, 'Integrations are only loaded on Everest Forms admin screens and OAuth callbacks.' );
		$this->assertInstanceOf( 'EVF_Deprecated_Action_Hooks', $this->evf->deprecated_hook_handlers['actions'] );
		$this->assertInstanceOf( 'EVF_Deprecated_Filter_Hooks', $this->evf->deprecated_hook_handlers['filters'] );
	}
}
