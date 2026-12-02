<?php

namespace Tests\Feature;

use Tests\TestCase;

final class UiPreviewTest extends TestCase
{
    public function test_preview_routes_render_expected_components(): void
    {
        $this->withoutVite();
        $pages = [
            '/preview' => 'Preview/Index',
            '/preview/login' => 'Auth/LoginPreview',
            '/preview/admin' => 'Admin/DashboardPreview',
            '/preview/admin/employees' => 'Admin/EmployeesPreview',
            '/preview/employee' => 'Employee/HomePreview',
            '/preview/employee/quiz' => 'Employee/QuizPreview',
            '/preview/components' => 'Preview/Components',
            '/preview/admin/evaluation' => 'Preview/ModulePlaceholder',
        ];

        foreach ($pages as $url => $component) {
            $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component($component));
        }
    }

    public function test_unknown_preview_module_is_not_found(): void
    {
        $this->get('/preview/admin/unknown')->assertNotFound();
    }

    public function test_preview_routes_are_disabled_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        foreach (['/preview', '/preview/login', '/preview/admin', '/preview/admin/employees', '/preview/employee', '/preview/employee/quiz', '/preview/components', '/preview/admin/evaluation'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_no_login_or_employee_write_route_exists(): void
    {
        $this->post('/preview/login')->assertStatus(405);
        $this->post('/preview/admin/employees')->assertStatus(405);
    }
}
