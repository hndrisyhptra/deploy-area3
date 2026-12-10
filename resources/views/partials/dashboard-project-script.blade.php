<script>
    function matrixDetailModal() {
        const filters = @js($dashboardFilters);
        const dashboardUrl = @js(route(request()->route()->getName()));
        return {
            open: false,
            loading: false,
            error: '',
            title: '',
            rows: [],
            count: 0,
            page: 1,
            lastPage: 1,
            requestId: 0,
            current: {},

            async show(params, page = 1) {
                const requestId = ++this.requestId;
                this.open = true;
                this.loading = true;
                this.error = '';
                this.rows = [];
                this.current = params;
                this.page = page;

                const query = new URLSearchParams({
                    category: params.category || params.program || filters.category || '',
                    region: params.region || filters.region || '',
                    branch: params.branch || filters.branch || '',
                    status: filters.status || '',
                    detail: params.metric || 'total',
                    page: String(page),
                });

                try {
                    const response = await fetch(dashboardUrl + '?' + query, {
                        headers: { Accept: 'application/json' },
                    });
                    const data = await response.json();
                    if (requestId !== this.requestId) return;
                    if (!response.ok) throw new Error(data.message);

                    this.title = data.title;
                    this.rows = data.rows;
                    this.count = data.count;
                    this.lastPage = data.last_page;
                } catch (error) {
                    if (requestId === this.requestId) {
                        this.error = 'Gagal memuat data LOP.';
                    }
                } finally {
                    if (requestId === this.requestId) this.loading = false;
                }
            },

            close() {
                this.requestId++;
                this.open = false;
            },
        };
    }


    function dashboardDeploymentTable(stageCube, stageKeys, category) {
        return {
            stageCube,
            stageKeys,
            stageFilterRegion: '',
            stageFilterBranch: '',
            stageExpanded: {},
            stageRegions() {
                return [...new Set(this.stageCube.map(row => row.region))].sort();
            },
            stageBranchOptions() {
                return [...new Set(this.stageCube
                    .filter(row => !this.stageFilterRegion || row.region === this.stageFilterRegion)
                    .map(row => row.branch))].sort();
            },
            stageResetFilters() {
                this.stageFilterRegion = '';
                this.stageFilterBranch = '';
            },
            stageFilteredCube() {
                return this.stageCube.filter(row =>
                    (!this.stageFilterRegion || row.region === this.stageFilterRegion) &&
                    (!this.stageFilterBranch || row.branch === this.stageFilterBranch)
                );
            },
            stageGroupedRows() {
                const regions = new Map();
                for (const row of this.stageFilteredCube()) {
                    if (!regions.has(row.region)) {
                        regions.set(row.region, { region: row.region, branches: new Map() });
                    }
                    const region = regions.get(row.region);
                    if (!region.branches.has(row.branch)) {
                        region.branches.set(row.branch, { name: row.branch });
                    }
                    const branch = region.branches.get(row.branch);
                    for (const key of this.stageKeys) {
                        region[key] = (region[key] || 0) + row[key];
                        branch[key] = (branch[key] || 0) + row[key];
                    }
                }
                return [...regions.values()].map(region => ({ ...region, branches: [...region.branches.values()] }));
            },
            stageGrandTotal() {
                const total = Object.fromEntries(this.stageKeys.map(key => [key, 0]));
                for (const row of this.stageFilteredCube()) {
                    for (const key of this.stageKeys) {
                        total[key] += row[key];
                    }
                }
                return total;
            },
            stageToggle(region) {
                this.stageExpanded[region] = !this.stageExpanded[region];
            },
            stageShow(region, branch, metric) {
                this.show({
                    region: region || this.stageFilterRegion,
                    branch: branch || this.stageFilterBranch,
                    category,
                    metric,
                });
            },
        };
    }

    function toggleRegion(regionClass, iconId) {
        const rows = document.querySelectorAll('.' + regionClass);
        const opened = Array.from(rows).some(row => row.classList.contains('hidden'));
        rows.forEach(row => row.classList.toggle('hidden', !opened));
        const icon = document.getElementById(iconId);
        if (icon) icon.style.transform = opened ? 'rotate(90deg)' : 'rotate(0deg)';
    }
</script>
