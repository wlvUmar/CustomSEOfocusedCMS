<?php
// UPDATED: controllers/admin/SEOController.php
// Replace the entire file

require_once BASE_PATH . '/models/SEO.php';
require_once BASE_PATH . '/models/JsonLdGenerator.php';

class SEOController extends Controller {
    private $seoModel;

    public function __construct() {
        parent::__construct();
        $this->seoModel = new SEO();
    }

    public function index() {
        $this->requireAuth();
        $settings = $this->seoModel->getSettings();
        $this->view('admin/seo/settings', ['settings' => $settings, 'pageName' => 'seo/settings']);
    }

    public function save() {
        $this->requireAuth();
        
        $isAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
        if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
            if ($isAjax) {
                $this->sendSeoJson(403, false, 'Session expired or security check failed. Reload the page and try again.');
            }
            $_SESSION['error'] = 'CSRF token validation failed';
            $this->redirect('/admin/seo');
            return;
        }
        
        $data = [
            // Basic info
            'site_name_ru' => trim($_POST['site_name_ru']),
            'site_name_uz' => trim($_POST['site_name_uz']),
            'meta_keywords_ru' => trim($_POST['meta_keywords_ru']),
            'meta_keywords_uz' => trim($_POST['meta_keywords_uz']),
            'meta_description_ru' => trim($_POST['meta_description_ru']),
            'meta_description_uz' => trim($_POST['meta_description_uz']),
            'phone' => trim($_POST['phone']),
            'email' => trim($_POST['email']),
            'address_ru' => trim($_POST['address_ru']),
            'address_uz' => trim($_POST['address_uz']),
            'working_hours_ru' => trim($_POST['working_hours_ru']),
            'working_hours_uz' => trim($_POST['working_hours_uz']),
            'google_review_url' => trim($_POST['google_review_url'] ?? ''),
            'google_maps_embed_url' => trim($_POST['google_maps_embed_url'] ?? ''),
            
            // Location
            'city' => trim($_POST['city'] ?? ''),
            'region' => trim($_POST['region'] ?? ''),
            'postal_code' => trim($_POST['postal_code'] ?? ''),
            'country' => trim($_POST['country'] ?? 'UZ'),
            
            // Organization
            'org_type' => trim($_POST['org_type'] ?? 'LocalBusiness'),
            'org_name_ru' => trim($_POST['org_name_ru'] ?? ''),
            'org_name_uz' => trim($_POST['org_name_uz'] ?? ''),
            'org_logo' => trim($_POST['org_logo'] ?? ''),
            // Clean descriptions: remove line breaks at input time
            'org_description_ru' => $this->cleanDescription($_POST['org_description_ru'] ?? ''),
            'org_description_uz' => $this->cleanDescription($_POST['org_description_uz'] ?? ''),
            'opening_hours' => trim($_POST['opening_hours'] ?? ''),
            'price_range' => trim($_POST['price_range'] ?? ''),
            
            // Social media
            'social_facebook' => trim($_POST['social_facebook'] ?? ''),
            'social_instagram' => trim($_POST['social_instagram'] ?? ''),
            'social_twitter' => trim($_POST['social_twitter'] ?? ''),
            'social_youtube' => trim($_POST['social_youtube'] ?? ''),
            'org_sameas_extra' => trim($_POST['org_sameas_extra'] ?? ''),
            
            // Service (global settings for auto-generation)
            'service_type' => trim($_POST['service_type'] ?? 'Service'),
            'area_served' => trim($_POST['area_served'] ?? ''),
            // Organization extras
            'org_latitude' => trim($_POST['org_latitude'] ?? ''),
            'org_longitude' => trim($_POST['org_longitude'] ?? ''),
            'org_schema_custom' => isset($_POST['org_schema_custom']) ? 1 : 0,
            'organization_schema_raw' => trim($_POST['organization_schema_raw'] ?? '')
        ];
        
        // Meta Pixel ID: numeric only (max 20 digits)
        $data['meta_pixel_id'] = substr(preg_replace('/\D/', '', (string)($_POST['meta_pixel_id'] ?? '')), 0, 20);

        // Generate JSON-LD schemas
        $data['organization_schema'] = $this->generateOrganizationSchema($data);
        $data['website_schema'] = $this->generateWebsiteSchema($data);
        
        // No longer generating static service_schema - it's now dynamic per page
        
        try {
            $this->seoModel->updateSettings($data);
        } catch (Throwable $e) {
            error_log('[SEOController::save] ' . $e->getMessage());
            if ($isAjax) {
                $this->sendSeoJson(500, false, 'Database error while saving: ' . $e->getMessage());
            }
            $_SESSION['error'] = 'Could not save SEO settings. See the server log.';
            $this->redirect('/admin/seo');
            return;
        }
        $_SESSION['success'] = 'SEO settings updated successfully';

        if ($isAjax) {
            // The page reloads after this so the saved values and the flash message show.
            $this->sendSeoJson(200, true, 'SEO settings updated successfully');
        }
        $this->redirect('/admin/seo');
    }

    private function sendSeoJson($status, $ok, $message) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    private function cleanDescription($text) {
        // Remove line breaks and normalize whitespace
        $text = str_replace(["\r\n", "\r", "\n"], ' ', $text);
        $text = preg_replace('/\s{2,}/', ' ', $text);
        return trim($text);
    }

    private function parseSameAsLinks($text) {
        $lines = preg_split('/\r\n|\r|\n/', $text);
        $links = [];
        foreach ($lines as $line) {
            $url = trim($line);
            if ($url === '') continue;
            $links[] = $url;
        }
        return array_values(array_unique($links));
    }
    
    private function generateOrganizationSchema($data) {
        $baseUrl = $this->getBaseUrl();
        $extraSameAs = $this->parseSameAsLinks($data['org_sameas_extra'] ?? '');

        // If admin provided a custom JSON-LD and enabled the toggle, validate and use it as-is (but enforce @id)
        if (!empty($data['org_schema_custom']) && !empty($data['organization_schema_raw'])) {
            $decoded = json_decode($data['organization_schema_raw'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                if (empty($decoded['@id'])) {
                    $decoded['@id'] = $baseUrl . '#organization';
                }
                if (empty($decoded['url'])) {
                    $decoded['url'] = $baseUrl;
                }
                if (!empty($decoded['description']) && is_string($decoded['description'])) {
                    $decoded['description'] = $this->cleanDescription($decoded['description']);
                }
                if (!empty($extraSameAs)) {
                    $existing = [];
                    if (!empty($decoded['sameAs']) && is_array($decoded['sameAs'])) {
                        $existing = $decoded['sameAs'];
                    }
                    $decoded['sameAs'] = array_values(array_unique(array_merge($existing, $extraSameAs)));
                }
                return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            }
            // If invalid JSON was provided, fall back to auto-generation so site remains valid
        }
        
        $socialMedia = array_filter([
            $data['social_facebook'],
            $data['social_instagram'],
            $data['social_twitter'],
            $data['social_youtube']
        ]);
        if (!empty($extraSameAs)) {
            $socialMedia = array_values(array_unique(array_merge($socialMedia, $extraSameAs)));
        }
        
        $openingHours = array_filter(explode("\n", $data['opening_hours']));
        
        return JsonLdGenerator::generateOrganization([
            'id' => $baseUrl . '#organization',
            'type' => $data['org_type'],
            'name' => !empty($data['org_name_ru']) ? $data['org_name_ru'] : $data['site_name_ru'],
            'url' => $baseUrl,
            'logo' => $data['org_logo'],
            'description' => $data['org_description_ru'],
            'telephone' => $data['phone'],
            'email' => $data['email'],
            'address' => $data['address_ru'],
            'city' => $data['city'],
            'region' => $data['region'],
            'postal' => $data['postal_code'],
            'country' => $data['country'],
            'opening_hours' => $openingHours,
            'price_range' => $data['price_range'],
            'social_media' => $socialMedia,
            'latitude' => $data['org_latitude'] ?? null,
            'longitude' => $data['org_longitude'] ?? null
        ]);
    }
    
    private function generateWebsiteSchema($data) {
        $baseUrl = $this->getBaseUrl();
        return JsonLdGenerator::generateWebsite([
            'name' => $data['site_name_ru'],
            'url' => $baseUrl,
            'description' => $data['meta_description_ru']
        ]);
    }

    private function getBaseUrl(): string {
        if (strpos(BASE_URL, '://') !== false) {
            return rtrim(BASE_URL, '/');
        }
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $protocol . '://' . rtrim($host, '/');
    }
}
