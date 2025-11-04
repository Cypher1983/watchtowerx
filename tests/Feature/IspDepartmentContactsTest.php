<?php

namespace Tests\Feature;

use App\Models\Isp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IspDepartmentContactsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test that ISP model can be created with department contact fields.
     */
    public function test_isp_model_can_be_created_with_department_contacts(): void
    {
        $ispData = [
            'name' => 'Test ISP',
            'code' => 'TEST',
            'contact_email' => 'general@testisp.com',
            'contact_phone' => '+1234567890',
            'info_email' => 'info@testisp.com',
            'info_phone' => '+1234567891',
            'sales_email' => 'sales@testisp.com',
            'sales_phone' => '+1234567892',
            'support_email' => 'support@testisp.com',
            'support_phone' => '+1234567893',
            'is_active' => true,
        ];

        $isp = Isp::create($ispData);

        $this->assertDatabaseHas('isps', $ispData);
        $this->assertEquals('general@testisp.com', $isp->contact_email);
        $this->assertEquals('+1234567890', $isp->contact_phone);
        $this->assertEquals('info@testisp.com', $isp->info_email);
        $this->assertEquals('+1234567891', $isp->info_phone);
        $this->assertEquals('sales@testisp.com', $isp->sales_email);
        $this->assertEquals('+1234567892', $isp->sales_phone);
        $this->assertEquals('support@testisp.com', $isp->support_email);
        $this->assertEquals('+1234567893', $isp->support_phone);
    }

    /**
     * Test that ISP model can be updated with department contact fields.
     */
    public function test_isp_model_can_be_updated_with_department_contacts(): void
    {
        $isp = Isp::factory()->create([
            'info_email' => null,
            'info_phone' => null,
            'sales_email' => null,
            'sales_phone' => null,
            'support_email' => null,
            'support_phone' => null,
        ]);

        $updateData = [
            'info_email' => 'newinfo@testisp.com',
            'info_phone' => '+1987654322',
            'sales_email' => 'newsales@testisp.com',
            'sales_phone' => '+1987654323',
            'support_email' => 'newsupport@testisp.com',
            'support_phone' => '+1987654324',
        ];

        $isp->update($updateData);

        $this->assertEquals('newinfo@testisp.com', $isp->fresh()->info_email);
        $this->assertEquals('+1987654322', $isp->fresh()->info_phone);
        $this->assertEquals('newsales@testisp.com', $isp->fresh()->sales_email);
        $this->assertEquals('+1987654323', $isp->fresh()->sales_phone);
        $this->assertEquals('newsupport@testisp.com', $isp->fresh()->support_email);
        $this->assertEquals('+1987654324', $isp->fresh()->support_phone);
    }

    /**
     * Test that department contact fields are included in fillable array.
     */
    public function test_department_contact_fields_are_fillable(): void
    {
        $fillable = (new Isp())->getFillable();

        $this->assertContains('contact_email', $fillable);
        $this->assertContains('contact_phone', $fillable);
        $this->assertContains('info_email', $fillable);
        $this->assertContains('info_phone', $fillable);
        $this->assertContains('sales_email', $fillable);
        $this->assertContains('sales_phone', $fillable);
        $this->assertContains('support_email', $fillable);
        $this->assertContains('support_phone', $fillable);
    }

    /**
     * Test that ISP factory creates valid department contact data.
     */
    public function test_isp_factory_creates_department_contacts(): void
    {
        $isp = Isp::factory()->create();

        $this->assertNotNull($isp->contact_email);
        $this->assertNotNull($isp->contact_phone);
        $this->assertNotNull($isp->info_email);
        $this->assertNotNull($isp->info_phone);
        $this->assertNotNull($isp->sales_email);
        $this->assertNotNull($isp->sales_phone);
        $this->assertNotNull($isp->support_email);
        $this->assertNotNull($isp->support_phone);
    }
}
