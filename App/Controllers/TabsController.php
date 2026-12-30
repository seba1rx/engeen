<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\AuthSession;
use Exhaust\Response\Response;
use Seba1rx\TabManager\TabManager;

/**
 * The endpoints of the seba1rx/tabmanager browser client on the app session (only routed with
 * tabmanager on). tabmanager's own /tabmanager/* open another PHP session, so the client is
 * pointed here (partials/head.html.twig). Every tab id is checked as a UUID v4 before the
 * session is touched.
 */
final class TabsController extends Controller
{
    /**
     * @return TabManager the tab handler that bootstrap.php gave to the session
     */
    private function manager(): TabManager
    {
        return app()->sessionManager->tabHandler;
    }

    /**
     * @return string|null tab id of the body (sendBeacon sends it as text, not JSON), if valid
     */
    private function bodyTab(): ?string
    {
        $body = json_decode((string) file_get_contents('php://input'), true);
        $tab = is_array($body) ? ($body['tab_id'] ?? null) : null;

        return is_string($tab) && TabManager::isValidTabId($tab) ? $tab : null;
    }

    /**
     * @return string|null tab id of the X-TabManager-TabId header, if valid
     */
    private function headerTab(): ?string
    {
        $tab = $_SERVER['HTTP_X_TABMANAGER_TABID'] ?? null;

        return is_string($tab) && TabManager::isValidTabId($tab) ? $tab : null;
    }

    /**
     * POST /tabs/new-tab
     *
     * @return Response the new tab is indexed
     */
    public function newTab(): Response
    {
        $tab = $this->bodyTab();
        if ($tab !== null) {
            $this->manager()->indexNewTab($tab);
        }

        return Response::json(['status' => 'ok']);
    }

    /**
     * POST /tabs/heartbeat: the tab is still alive.
     *
     * @return Response the tab's last activity is now
     */
    public function heartbeat(): Response
    {
        $tab = $this->headerTab();
        if ($tab !== null) {
            $this->manager()->touchTab($tab);
        }

        return Response::json(['status' => 'ok']);
    }

    /**
     * POST /tabs/tab-close (beforeunload, also on a reload).
     *
     * @return Response the tab is marked inactive
     */
    public function close(): Response
    {
        $tab = $this->bodyTab();
        if ($tab !== null) {
            $this->manager()->markInactiveTab($tab);
        }

        return Response::json(['status' => 'ok']);
    }

    /**
     * GET /tabs/tab-status
     *
     * @return Response {indexed, tab_id, authenticated}: whether the tab still has its data in the
     *         session, and whether the session still has a user (tabs.js tells an ended session,
     *         e.g. a logout in another tab, from a tab whose data was cleaned up)
     */
    public function status(): Response
    {
        $tab = $this->headerTab();

        return Response::json([
            'indexed' => $tab !== null && $this->manager()->isTabIndexed($tab),
            'tab_id' => $tab,
            'authenticated' => AuthSession::isAuthenticated(),
        ]);
    }
}
