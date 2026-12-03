import { Suspense, lazy } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { ToastContainer } from '@/components/ui/ToastContainer';
import { LoginPage } from '@/core/pages/LoginPage';
import { AppShell } from '@/core/shell/AppShell';
import { useAppStore } from '@/store/useAppStore';

const DashboardPage = lazy(() => import('@/core/pages/DashboardPage').then((m) => ({ default: m.DashboardPage })));
const ModulesPage = lazy(() => import('@/core/pages/ModulesPage').then((m) => ({ default: m.ModulesPage })));
const IamUsersPage = lazy(() => import('@/core/pages/IamUsersPage').then((m) => ({ default: m.IamUsersPage })));
const IamRolesPage = lazy(() => import('@/core/pages/IamRolesPage').then((m) => ({ default: m.IamRolesPage })));
const AuditLogsPage = lazy(() => import('@/core/pages/AuditLogsPage').then((m) => ({ default: m.AuditLogsPage })));
const SettingsPage = lazy(() => import('@/core/pages/SettingsPage').then((m) => ({ default: m.SettingsPage })));
const WebhooksPage = lazy(() => import('@/core/pages/WebhooksPage').then((m) => ({ default: m.WebhooksPage })));

const ContactsPage = lazy(() => import('@/modules/pages/ContactsPage').then((m) => ({ default: m.ContactsPage })));
const ProductsPage = lazy(() => import('@/modules/pages/ProductsPage').then((m) => ({ default: m.ProductsPage })));
const CrmPage = lazy(() => import('@/modules/pages/CrmPage').then((m) => ({ default: m.CrmPage })));
const SalesPage = lazy(() => import('@/modules/pages/SalesPage').then((m) => ({ default: m.SalesPage })));
const PurchasePage = lazy(() => import('@/modules/pages/PurchasePage').then((m) => ({ default: m.PurchasePage })));
const InventoryPage = lazy(() => import('@/modules/pages/InventoryPage').then((m) => ({ default: m.InventoryPage })));
const InvoicingPage = lazy(() => import('@/modules/pages/InvoicingPage').then((m) => ({ default: m.InvoicingPage })));
const AccountingPage = lazy(() => import('@/modules/pages/AccountingPage').then((m) => ({ default: m.AccountingPage })));
const HrPage = lazy(() => import('@/modules/pages/HrPage').then((m) => ({ default: m.HrPage })));
const PayrollPage = lazy(() => import('@/modules/pages/PayrollPage').then((m) => ({ default: m.PayrollPage })));
const ProjectsPage = lazy(() => import('@/modules/pages/ProjectsPage').then((m) => ({ default: m.ProjectsPage })));
const HelpdeskPage = lazy(() => import('@/modules/pages/HelpdeskPage').then((m) => ({ default: m.HelpdeskPage })));
const PosPage = lazy(() => import('@/modules/pages/PosPage').then((m) => ({ default: m.PosPage })));
const ManufacturingPage = lazy(() => import('@/modules/pages/ManufacturingPage').then((m) => ({ default: m.ManufacturingPage })));
const DocumentsPage = lazy(() => import('@/modules/pages/DocumentsPage').then((m) => ({ default: m.DocumentsPage })));
const AiPage = lazy(() => import('@/modules/pages/AiPage').then((m) => ({ default: m.AiPage })));
const WorkflowsPage = lazy(() => import('@/modules/pages/WorkflowsPage').then((m) => ({ default: m.WorkflowsPage })));
const AppBuilderPage = lazy(() => import('@/modules/pages/AppBuilderPage').then((m) => ({ default: m.AppBuilderPage })));
const ReportsPage = lazy(() => import('@/modules/pages/ReportsPage').then((m) => ({ default: m.ReportsPage })));
const MarketplacePage = lazy(() => import('@/modules/pages/MarketplacePage').then((m) => ({ default: m.MarketplacePage })));
const SaasAdminPage = lazy(() => import('@/modules/pages/SaasAdminPage').then((m) => ({ default: m.SaasAdminPage })));
const WebsiteBuilderPage = lazy(() => import('@/modules/pages/WebsiteBuilderPage').then((m) => ({ default: m.WebsiteBuilderPage })));
const EcommerceStorePage = lazy(() => import('@/modules/pages/EcommerceStorePage').then((m) => ({ default: m.EcommerceStorePage })));
const DataImportPage = lazy(() => import('@/modules/pages/DataImportPage').then((m) => ({ default: m.DataImportPage })));
const ExpensesPage = lazy(() => import('@/modules/pages/ExpensesPage').then((m) => ({ default: m.ExpensesPage })));
const FleetPage = lazy(() => import('@/modules/pages/FleetPage').then((m) => ({ default: m.FleetPage })));
const MarketingPage = lazy(() => import('@/modules/pages/MarketingPage').then((m) => ({ default: m.MarketingPage })));
const AssetsPage = lazy(() => import('@/modules/pages/AssetsPage').then((m) => ({ default: m.AssetsPage })));
const CollaborationPage = lazy(() => import('@/modules/pages/CollaborationPage').then((m) => ({ default: m.CollaborationPage })));
const PortalPage = lazy(() => import('@/modules/pages/PortalPage').then((m) => ({ default: m.PortalPage })));
const HealthcarePage = lazy(() => import('@/modules/pages/HealthcarePage').then((m) => ({ default: m.HealthcarePage })));
const EducationPage = lazy(() => import('@/modules/pages/EducationPage').then((m) => ({ default: m.EducationPage })));
const GrantsPage = lazy(() => import('@/modules/pages/GrantsPage').then((m) => ({ default: m.GrantsPage })));
const PublicSitePage = lazy(() => import('@/modules/pages/PublicSitePage').then((m) => ({ default: m.PublicSitePage })));

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: 1,
      staleTime: 15_000,
    },
  },
});

function ProtectedRoute({ children }: { children: React.ReactNode }) {
  const token = useAppStore((s) => s.token);
  if (!token) {
    return <Navigate to="/login" replace />;
  }
  return <>{children}</>;
}

function PageFallback() {
  return (
    <div className="flex items-center justify-center py-16 text-xs font-medium text-slate-500">
      Loading module...
    </div>
  );
}

export function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <BrowserRouter>
        <Suspense fallback={<PageFallback />}>
          <Routes>
            <Route path="/login" element={<LoginPage />} />
            <Route path="/site" element={<PublicSitePage />} />
            <Route path="/site/:slug" element={<PublicSitePage />} />
            <Route
              path="/"
              element={
                <ProtectedRoute>
                  <AppShell />
                </ProtectedRoute>
              }
            >
              <Route index element={<DashboardPage />} />
              <Route path="modules" element={<ModulesPage />} />
              <Route path="iam/users" element={<IamUsersPage />} />
              <Route path="iam/roles" element={<IamRolesPage />} />
              <Route path="audit-logs" element={<AuditLogsPage />} />
              <Route path="settings" element={<SettingsPage />} />
              <Route path="webhooks" element={<WebhooksPage />} />
              <Route path="contacts" element={<ContactsPage />} />
              <Route path="products" element={<ProductsPage />} />
              <Route path="crm" element={<CrmPage />} />
              <Route path="sales" element={<SalesPage />} />
              <Route path="purchase" element={<PurchasePage />} />
              <Route path="inventory" element={<InventoryPage />} />
              <Route path="invoicing" element={<InvoicingPage />} />
              <Route path="accounting" element={<AccountingPage />} />
              <Route path="hr" element={<HrPage />} />
              <Route path="payroll" element={<PayrollPage />} />
              <Route path="projects" element={<ProjectsPage />} />
              <Route path="helpdesk" element={<HelpdeskPage />} />
              <Route path="pos" element={<PosPage />} />
              <Route path="manufacturing" element={<ManufacturingPage />} />
              <Route path="documents" element={<DocumentsPage />} />
              <Route path="ai" element={<AiPage />} />
              <Route path="workflows" element={<WorkflowsPage />} />
              <Route path="app-builder" element={<AppBuilderPage />} />
              <Route path="reports" element={<ReportsPage />} />
              <Route path="marketplace" element={<MarketplacePage />} />
              <Route path="saas" element={<SaasAdminPage />} />
              <Route path="website" element={<WebsiteBuilderPage />} />
              <Route path="ecommerce" element={<EcommerceStorePage />} />
              <Route path="data-import" element={<DataImportPage />} />
              <Route path="expenses" element={<ExpensesPage />} />
              <Route path="fleet" element={<FleetPage />} />
              <Route path="marketing" element={<MarketingPage />} />
              <Route path="assets" element={<AssetsPage />} />
              <Route path="collaboration" element={<CollaborationPage />} />
              <Route path="portal" element={<PortalPage />} />
              <Route path="healthcare" element={<HealthcarePage />} />
              <Route path="education" element={<EducationPage />} />
              <Route path="grants" element={<GrantsPage />} />
            </Route>
            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes>
        </Suspense>
      </BrowserRouter>
      <ToastContainer />
    </QueryClientProvider>
  );
}

export default App;
