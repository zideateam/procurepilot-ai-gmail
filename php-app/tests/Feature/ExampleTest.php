<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('GitHub');
        $response->assertSee('https://github.com/zideateam/procurepilot-ai-gmail');
        $response->assertSee('Project workflow');
        $response->assertSee(route('project.workflow'));
    }

    public function test_the_project_workflow_document_is_available(): void
    {
        $response = $this->get(route('project.workflow'));

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertSee('ProcurePilot');
    }
}
